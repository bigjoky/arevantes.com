<?php

namespace App\Services\Supply;

use App\Models\CompanyItem;
use App\Models\Expense;
use App\Models\PurchaseDocument;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Alta, movimientos y baja de lo que la empresa compra para sí misma. No crea
 * gastos ni asientos: la factura se registra en Facturación y aquí se enlaza.
 */
final class CompanyItems
{
    /** Movimiento => estados desde los que se puede hacer. */
    private const FROM = [
        'assigned' => ['available', 'assigned'],
        'returned' => ['assigned'],
        'repair' => ['available', 'assigned'],
        'repaired' => ['repair'],
        'consumed' => ['available'],
        'lost' => ['available', 'assigned', 'repair'],
        'found' => ['lost'],
        'retired' => ['available', 'assigned', 'repair', 'lost'],
    ];

    private const TO = [
        'assigned' => 'assigned', 'returned' => 'available', 'repair' => 'repair', 'repaired' => 'available',
        'consumed' => 'available', 'lost' => 'lost', 'found' => 'available', 'retired' => 'retired',
    ];

    /** @return list<string> */
    public static function actions(CompanyItem $item): array
    {
        // El material se gasta por cantidad; lo demás se entrega, se repara y vuelve.
        $allowed = $item->kind === 'material' ? ['consumed', 'lost', 'found', 'retired'] : array_values(array_diff(array_keys(self::FROM), ['consumed']));

        return array_values(array_filter($allowed, fn (string $type) => in_array($item->status, self::FROM[$type], true)));
    }

    /**
     * Una compra con varias líneas. Cada herramienta o equipo tiene su propia
     * ficha; el material comparte una con su cantidad.
     *
     * @param  array<string, mixed>  $purchase
     * @param  list<array<string, mixed>>  $lines
     */
    public function register(array $purchase, array $lines, User $user): int
    {
        return DB::transaction(function () use ($purchase, $lines, $user): int {
            $this->guardInvoiceAmount($purchase, array_sum(array_map(fn ($line) => (float) ($line['unit_cost'] ?? 0) * (float) $line['quantity'], $lines)), 'lines');
            $created = 0;
            foreach ($lines as $line) {
                $copies = $line['kind'] === 'material' ? 1 : (int) $line['quantity'];
                $quantity = $line['kind'] === 'material' ? $line['quantity'] : 1;
                for ($copy = 0; $copy < $copies; $copy++) {
                    $item = CompanyItem::create([...$purchase, ...$line, 'quantity' => $quantity, 'remaining_quantity' => $quantity, 'status' => 'available', 'created_by' => $user->id]);
                    $item->update(['code' => CompanyItem::KINDS[$item->kind].'-'.str_pad((string) $item->id, 5, '0', STR_PAD_LEFT)]);
                    $item->events()->create(['type' => 'registered', 'quantity' => $quantity, 'occurred_on' => $item->purchased_on, 'created_by' => $user->id]);
                    $created++;
                }
            }

            return $created;
        });
    }

    /** @param array<string, mixed> $data */
    public function update(CompanyItem $item, array $data): void
    {
        DB::transaction(function () use ($item, $data): void {
            $item = CompanyItem::lockForUpdate()->findOrFail($item->id);
            $item->fill($data);
            if ($item->isDirty(['unit_cost', 'expense_id', 'purchase_document_id'])) {
                $this->guardInvoiceAmount($item->only(['expense_id', 'purchase_document_id']), (float) $item->unit_cost * (float) $item->quantity, 'unit_cost', $item->id);
            }
            $item->save();
        });
    }

    /** @param array{type: string, occurred_on: string, holder_id?: int|null, quantity?: mixed, notes?: string|null} $data */
    public function record(CompanyItem $item, array $data, User $user): void
    {
        DB::transaction(function () use ($item, $data, $user): void {
            $item = CompanyItem::lockForUpdate()->findOrFail($item->id);
            $type = $data['type'];
            if (! in_array($type, self::actions($item), true)) {
                throw ValidationException::withMessages(['type' => __('This movement is not possible in the current state of the item.')]);
            }
            if ($data['occurred_on'] < $item->purchased_on->toDateString()) {
                throw ValidationException::withMessages(['occurred_on' => __('The movement cannot be earlier than the purchase.')]);
            }
            $changes = ['status' => self::TO[$type], 'holder_id' => $type === 'assigned' ? $data['holder_id'] : null];
            if ($type === 'consumed') {
                // Milésimas enteras: evita que un resto decimal deje material fantasma.
                $left = (int) round((float) $item->remaining_quantity * 1000) - (int) round((float) $data['quantity'] * 1000);
                if ($left < 0) {
                    throw ValidationException::withMessages(['quantity' => __('There is not that much material left.')]);
                }
                $changes = ['remaining_quantity' => $left / 1000, 'status' => $left === 0 ? 'consumed' : 'available'];
            }
            // En una devolución queda anotado quién lo tenía.
            $holder = $type === 'assigned' ? $data['holder_id'] : $item->holder_id;
            $item->update($changes);
            $item->events()->create([
                'type' => $type, 'quantity' => $type === 'consumed' ? $data['quantity'] : null, 'holder_id' => $holder,
                'occurred_on' => $data['occurred_on'], 'notes' => $data['notes'] ?? null, 'created_by' => $user->id,
            ]);
        });
    }

    /** Solo deshace un alta equivocada; con movimientos se da de baja para conservar el historial. */
    public function delete(CompanyItem $item): void
    {
        DB::transaction(function () use ($item): void {
            $item = CompanyItem::lockForUpdate()->findOrFail($item->id);
            if ($item->events()->where('type', '<>', 'registered')->exists()) {
                throw ValidationException::withMessages(['item' => __('This item has movements: retire it instead of deleting it.')]);
            }
            $item->delete();
        });
    }

    /** Gastos de herramientas, materiales o inmovilizado que aún no tienen ninguna ficha. */
    public function pendingExpenses(): Builder
    {
        return Expense::query()
            ->whereHas('category', fn ($query) => $query->whereIn('code', ['tools', 'materials'])->orWhere('expense_account_code', 'like', '2%'))
            ->whereNotIn('id', CompanyItem::whereNotNull('expense_id')->select('expense_id'))
            ->whereNotIn('id', DB::table('company_item_dismissals')->select('expense_id'));
    }

    /** Lo dado de alta con una factura no puede valer más que su base imponible. */
    private function guardInvoiceAmount(array $purchase, float $amount, string $field, ?int $except = null): void
    {
        $column = ($purchase['expense_id'] ?? null) ? 'expense_id' : (($purchase['purchase_document_id'] ?? null) ? 'purchase_document_id' : null);
        if ($column === null) {
            return;
        }
        $invoice = $column === 'expense_id'
            ? Expense::lockForUpdate()->findOrFail($purchase['expense_id'])
            : PurchaseDocument::lockForUpdate()->findOrFail($purchase['purchase_document_id']);
        if (($invoice->currency_code ?? 'EUR') !== 'EUR') {
            return;
        }
        $linked = (float) CompanyItem::where($column, $invoice->id)->when($except, fn ($query) => $query->whereKeyNot($except))->sum(DB::raw('coalesce(unit_cost, 0) * quantity'));
        // Un euro de margen por el redondeo de repartir la base entre unidades.
        if ($linked + $amount > (float) $invoice->subtotal + 1) {
            throw ValidationException::withMessages([$field => __('The items add up to more than the invoice amount before VAT (:amount €).', ['amount' => number_format((float) $invoice->subtotal, 2, ',', '.')])]);
        }
    }
}
