<?php

namespace App\Services\Banking;

use App\Models\AuditLog;
use App\Models\BankCardImport;
use App\Models\BankCardMovement;
use App\Models\BankFinancialProduct;
use App\Models\JournalEntry;
use App\Models\LedgerAccount;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Services\Accounting\JournalPoster;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Statement of a credit card: each purchase is linked to its registered payment, posted without a
 * document or dismissed. The monthly bill is a movement of the bank account and is resolved there.
 */
class CardMovementManager
{
    public function __construct(private StatementImporter $importer, private JournalPoster $poster) {}

    /** @return array{created: int, duplicates: int, rows: list<array<string, mixed>>} */
    public function preview(BankFinancialProduct $card, UploadedFile $file, bool $purchasesArePositive): array
    {
        $this->assertStatement($card);
        $rows = $this->rows($file, $purchasesArePositive);
        $known = $this->known($card, $rows);
        $rows = array_map(fn (array $row) => [...$row, 'is_new' => ! isset($known[$row['import_hash']])], $rows);
        $created = count(array_filter($rows, fn (array $row) => $row['is_new']));

        return ['created' => $created, 'duplicates' => count($rows) - $created, 'rows' => $rows];
    }

    public function import(BankFinancialProduct $card, UploadedFile $file, bool $purchasesArePositive, User $user): BankCardImport
    {
        return DB::transaction(function () use ($card, $file, $purchasesArePositive, $user) {
            $card = BankFinancialProduct::lockForUpdate()->findOrFail($card->id);
            $preview = $this->preview($card, $file, $purchasesArePositive);
            if ($preview['created'] === 0) {
                $this->fail('statement', 'El archivo no contiene movimientos nuevos.');
            }
            $import = BankCardImport::create([
                'bank_financial_product_id' => $card->id, 'imported_by' => $user->id, 'filename' => mb_substr($file->getClientOriginalName(), 0, 255),
                'file_hash' => hash_file('sha256', $file->getRealPath()), 'created_movements' => $preview['created'], 'duplicate_movements' => $preview['duplicates'],
            ]);
            $rows = array_map(fn (array $row) => [
                'bank_financial_product_id' => $card->id, 'bank_card_import_id' => $import->id, 'booked_on' => $row['booked_on'], 'amount' => $row['amount'],
                'currency' => $card->currency, 'description' => $row['description'], 'reference' => $row['reference'], 'import_hash' => $row['import_hash'],
                'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
            ], array_values(array_filter($preview['rows'], fn (array $row) => $row['is_new'])));
            foreach (array_chunk($rows, 200) as $chunk) {
                BankCardMovement::insert($chunk);
            }

            return $import;
        });
    }

    public function rollback(BankCardImport $import, string $reason, User $user): void
    {
        DB::transaction(function () use ($import, $reason, $user) {
            $import = BankCardImport::lockForUpdate()->findOrFail($import->id);
            if ($import->rolled_back_at) {
                $this->fail('reason', 'Esta importación ya se había deshecho.');
            }
            $movements = $import->movements()->lockForUpdate()->get();
            if ($movements->contains(fn (BankCardMovement $movement) => $movement->status !== 'pending') || $this->entries($movements->modelKeys())->exists()) {
                $this->fail('reason', 'Hay movimientos de esta importación ya resueltos o con asientos. No se puede deshacer entera.');
            }
            $import->movements()->delete();
            $import->update(['rolled_back_at' => now(), 'rolled_back_by' => $user->id, 'rollback_reason' => $reason]);
        });
    }

    public function match(BankCardMovement $movement, SupplierPayment $payment, User $user): void
    {
        abort_unless(ControlledReconciliation::authorized($user), 403);
        DB::transaction(function () use ($movement, $payment, $user) {
            $movement = $this->pending($movement);
            $payment = SupplierPayment::with(['expense', 'purchaseDocument'])->lockForUpdate()->findOrFail($payment->id);
            if (! $this->compatible($movement, $payment)) {
                $this->fail('payment', 'El pago debe estar hecho con esta tarjeta, por el mismo importe y seguir sin vincular.');
            }
            $this->resolve($movement, $user, ['status' => 'matched', 'supplier_payment_id' => $payment->id]);
        });
    }

    /** Payments of this card with the exact amount that no statement line explains yet. */
    public function compatible(BankCardMovement $movement, SupplierPayment $payment): bool
    {
        return $payment->funding_source_type === 'card'
            && (int) $payment->funding_source_id === $movement->bank_financial_product_id
            && $this->cents($movement->amount) === -$this->cents($payment->amount)
            && ($payment->expense?->currency_code ?? $movement->currency) === $movement->currency
            && ! BankCardMovement::where('supplier_payment_id', $payment->id)->exists();
    }

    public function post(BankCardMovement $movement, LedgerAccount $counterpart, User $user): void
    {
        DB::transaction(function () use ($movement, $counterpart, $user) {
            $movement = $this->pending($movement);
            $cardAccount = $movement->card->ledgerAccount;
            if (! $cardAccount?->is_active || ! $cardAccount->is_postable) {
                $this->fail('account_code', 'La tarjeta no tiene una cuenta contable de deuda activa.');
            }
            if ($movement->currency !== 'EUR') {
                $this->fail('account_code', 'Solo se contabilizan desde aquí los movimientos en euros.');
            }
            // The bill is posted from the bank movement: doing it here as well would count it twice.
            if ($counterpart->id === $cardAccount->id || str_starts_with($counterpart->code, '57')) {
                $this->fail('account_code', 'El recibo de la tarjeta se contabiliza desde los movimientos del banco. Aquí elige la cuenta del gasto.');
            }
            $amount = ltrim((string) $movement->amount, '-');
            $purchase = (float) $movement->amount < 0;
            $lines = [
                ['account_code' => $counterpart->code, 'description' => $counterpart->name, 'debit' => $purchase ? $amount : 0, 'credit' => $purchase ? 0 : $amount],
                ['account_code' => $cardAccount->code, 'debit' => $purchase ? 0 : $amount, 'credit' => $purchase ? $amount : 0],
            ];
            // A movement may be posted again after undoing it, and each entry needs its own event.
            $event = 'card_posting_'.($this->entries([$movement->id])->count() + 1);
            $entry = $this->poster->post($movement->booked_on->toDateString(), mb_substr($movement->card->name.' · '.$movement->description, 0, 255), $purchase ? $lines : array_reverse($lines), $user->id, 'card_posting', $movement, $event);
            $this->resolve($movement, $user, ['status' => 'accounted', 'counterpart_account_id' => $counterpart->id, 'journal_entry_id' => $entry->id]);
        });
    }

    /** For lines that need no entry of their own, such as the payment of the bill. */
    public function dismiss(BankCardMovement $movement, string $reason, User $user): void
    {
        DB::transaction(fn () => $this->resolve($this->pending($movement), $user, ['status' => 'dismissed', 'resolution_reason' => $reason]));
    }

    public function undo(BankCardMovement $movement, string $reason, User $user): void
    {
        DB::transaction(function () use ($movement, $reason, $user) {
            $movement = BankCardMovement::lockForUpdate()->findOrFail($movement->id);
            abort_unless(match ($movement->status) {
                'matched' => $user->can('correct-bank-reconciliations'),
                'accounted' => $user->can('manage-accounting'),
                default => $user->can('manage-treasury'),
            }, 403);
            if ($movement->status === 'pending') {
                $this->fail('reason', 'El movimiento ya está por revisar.');
            }
            $before = $movement->only(['status', 'supplier_payment_id', 'counterpart_account_id', 'journal_entry_id', 'resolution_reason']);
            $reversal = null;
            if ($entry = $movement->journalEntry()->with('lines.account:id,code')->first()) {
                $reversal = $this->poster->post(now()->toDateString(), __('Reversal of :entry', ['entry' => $entry->number]), $entry->lines->map(fn ($line) => [
                    'account_code' => $line->account->code, 'description' => $line->description, 'debit' => $line->credit, 'credit' => $line->debit,
                ])->all(), $user->id, 'reversal', null, 'reversal', $entry);
            }
            $movement->update(['status' => 'pending', 'supplier_payment_id' => null, 'counterpart_account_id' => null, 'journal_entry_id' => null, 'resolution_reason' => null, 'resolved_by' => null, 'resolved_at' => null]);
            AuditLog::create(['user_id' => $user->id, 'event' => 'card_movement_reopened', 'auditable_type' => $movement->getMorphClass(), 'auditable_id' => $movement->id, 'old_values' => $before, 'new_values' => ['status' => 'pending', 'reason' => $reason, 'reversal_entry_id' => $reversal?->id]]);
        });
    }

    /** @return list<array{booked_on: string, amount: string, description: string, reference: ?string, import_hash: string}> */
    private function rows(UploadedFile $file, bool $purchasesArePositive): array
    {
        $occurrences = [];
        $rows = [];
        foreach ($this->importer->csvRows($file) as $row) {
            if ($row['amount'] === 0.0) {
                continue;
            }
            $amount = number_format($purchasesArePositive ? -$row['amount'] : $row['amount'], 2, '.', '');
            $key = implode('|', [$row['date'], $amount, $row['reference'], $row['description']]);
            $occurrences[$key] = ($occurrences[$key] ?? 0) + 1;
            $rows[] = ['booked_on' => $row['date'], 'amount' => $amount, 'description' => $row['description'] ?: 'Movimiento de tarjeta', 'reference' => $row['reference'] !== null && $row['reference'] !== '' ? mb_substr($row['reference'], 0, 255) : null, 'import_hash' => hash('sha256', $key.'|'.$occurrences[$key])];
        }

        return $rows;
    }

    /** @param list<array<string, mixed>> $rows */
    private function known(BankFinancialProduct $card, array $rows): array
    {
        $known = [];
        foreach (array_chunk(array_column($rows, 'import_hash'), 500) as $hashes) {
            $known += BankCardMovement::where('bank_financial_product_id', $card->id)->whereIn('import_hash', $hashes)->pluck('id', 'import_hash')->all();
        }

        return $known;
    }

    private function assertStatement(BankFinancialProduct $card): void
    {
        if ($card->type !== 'credit_card') {
            $this->fail('statement', 'Solo las tarjetas de crédito tienen extracto propio. Las compras con tarjeta de débito llegan con el extracto de la cuenta.');
        }
    }

    private function pending(BankCardMovement $movement): BankCardMovement
    {
        $movement = BankCardMovement::with('card.ledgerAccount')->lockForUpdate()->findOrFail($movement->id);
        if ($movement->status !== 'pending') {
            $this->fail('movement', 'Este movimiento ya está resuelto. Actualiza la página.');
        }

        return $movement;
    }

    private function resolve(BankCardMovement $movement, User $user, array $values): void
    {
        $movement->update([...$values, 'resolved_by' => $user->id, 'resolved_at' => now()]);
    }

    private function entries(array $movementIds)
    {
        return JournalEntry::where('source_type', (new BankCardMovement)->getMorphClass())->whereIn('source_id', $movementIds);
    }

    private function cents(mixed $amount): int
    {
        return (int) round((float) $amount * 100);
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => __($message)]);
    }
}
