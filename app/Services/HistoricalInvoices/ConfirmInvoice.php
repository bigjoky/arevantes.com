<?php

namespace App\Services\HistoricalInvoices;

use App\Models\AuditLog;
use App\Models\CompanyProfile;
use App\Models\Expense;
use App\Models\FiscalYear;
use App\Models\Supplier;
use App\Models\TaxReturn;
use App\Models\User;
use App\Services\Accounting\AccountingPeriodManager;
use App\Services\Finance\ReceivedInvoiceIdentity;
use App\Services\Finance\ReceivedInvoiceIntake;
use App\Services\Security\PermissionResolver;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Confirms only the narrow supported case; unresolved documents remain in staging. */
final class ConfirmInvoice
{
    public function confirm(int $rowId, User $user, string $accountingDate, ?int $selectedYear = null): Expense
    {
        abort_unless(config('fiscal.historical_invoice_2026') && $user->hasRole('admin') && $user->permission_profile_id
            && $user->can('manage-accounting') && app(PermissionResolver::class)->allows($user, 'manage-historical-invoices-2026'), 403);

        return DB::transaction(function () use ($rowId, $user, $accountingDate, $selectedYear) {
            $row = DB::table('historical_invoice_rows')->where('id', $rowId)->lockForUpdate()->first();
            abort_unless($row, 404);
            $data = json_decode($row->document, true, flags: JSON_THROW_ON_ERROR);
            $year = (int) ($data['_staging_year'] ?? 2026);
            if (! in_array($year, [2024, 2025, 2026], true) || ($selectedYear !== null && $selectedYear !== $year)) {
                throw ValidationException::withMessages(['year' => 'La preparación pertenece a otro ejercicio.']);
            }
            if ($row->expense_id) {
                return Expense::findOrFail($row->expense_id);
            }
            if ($row->status !== 'review_required') {
                throw ValidationException::withMessages(['row' => 'El estado de la preparación no permite registrarla.']);
            }
            $version = (int) (DB::table('historical_invoice_batches')->where('id', $row->batch_id)->value('template_version') ?? 1);
            if ($version === 2) {
                $data['accounting_date'] = $accountingDate;
                $lines = $this->validateV2($data, $year, $row);
                $withholdingRate = $data['withholding_rate'];
                $withholdingAmount = $data['withholding_amount'];
            } else {
                $unsupportedFields = array_values(array_diff(array_keys($data), [...CsvReader::COLUMNS, 'supplier_id', 'expense_category_id', 'notes', '_staging_year']));
                if ($unsupportedFields !== []) {
                    throw ValidationException::withMessages(['row' => 'El documento contiene campos no admitidos en esta regularización: '.implode(', ', $unsupportedFields).'.']);
                }
                // A receipt date identical to the issue date adds no fiscal fact to
                // this narrow flow. Older imports commonly repeated it in both
                // columns, which must not turn an otherwise simple invoice into a
                // review case. A different receipt date is still intentionally
                // blocked: it needs the separate documentary/fiscal treatment.
                if (($data['received_date'] ?? null) === ($data['issue_date'] ?? null)) {
                    $data['received_date'] = null;
                }
                if (filled($data['received_date'] ?? null)) {
                    throw ValidationException::withMessages(['received_date' => 'La fecha de recepción es distinta de la emisión y requiere revisión documental y fiscal antes de registrar la factura.']);
                }
                $data['accounting_date'] = $accountingDate;
                Validator::make($data, [
                    'supplier_id' => ['required', 'integer', 'exists:suppliers,id'],
                    'expense_category_id' => ['required', 'integer', 'exists:expense_categories,id'],
                    'supplier_tax_id' => ['required', 'string', 'max:32'],
                    'supplier_number' => ['required', 'string', 'max:255'],
                    'issue_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.($year === 2024 ? '2024-06-18' : $year.'-01-01'), 'before_or_equal:'.$year.'-12-31', 'before_or_equal:today'],
                    'operation_date' => ['nullable', 'date_format:Y-m-d'],
                    'received_date' => ['nullable', 'date_format:Y-m-d'],
                    'due_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:issue_date'],
                    'accounting_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:issue_date'],
                    'taxable_base' => ['required', 'numeric', 'decimal:0,2', 'min:0'],
                    'vat_rate' => ['required', 'numeric', 'between:0,100'],
                    'vat_amount' => ['required', 'numeric', 'decimal:0,2', 'min:0'],
                    'withholding_rate' => ['required', 'numeric', 'in:0,0.0,0.00'],
                    'withholding_amount' => ['required', 'numeric', 'in:0,0.0,0.00'],
                    'total' => ['required', 'numeric', 'decimal:0,2', 'min:0'],
                    'purchase_document_id' => ['prohibited'], 'deduction_year' => ['prohibited'], 'deduction_quarter' => ['prohibited'],
                    'attachments' => ['prohibited'],
                    'notes' => ['nullable', 'string', 'max:2000'],
                ])->validate();
                if (json_decode($row->errors, true, flags: JSON_THROW_ON_ERROR) !== []) {
                    throw ValidationException::withMessages(['row' => 'La preparación contiene incidencias pendientes de revisión.']);
                }
                $base = BigDecimal::of($data['taxable_base']);
                $vat = BigDecimal::of($data['vat_amount']);
                if (! $base->multipliedBy($data['vat_rate'])->dividedBy(100, 2, RoundingMode::HALF_UP)->isEqualTo($vat)
                    || ! $base->plus($vat)->isEqualTo(BigDecimal::of($data['total']))) {
                    throw ValidationException::withMessages(['total' => 'El desglose fiscal no coincide con el total.']);
                }
                $lines = [['taxable_base' => $data['taxable_base'], 'tax_rate' => $data['vat_rate'], 'tax_amount' => $data['vat_amount']]];
                $withholdingRate = 0;
                $withholdingAmount = 0;
            }
            $taxKey = fn ($id) => strtoupper(str_replace([' ', '-', '.'], '', trim($id ?? '')));
            // Ordinary expense registration locks fiscal identity before touching
            // supplier accounts. Keep the same order to avoid inverse waits.
            $identity = app(ReceivedInvoiceIdentity::class);
            $identity->lockInput('ES', $data['supplier_tax_id'], 'invoice', $data['supplier_number']);
            $supplier = Supplier::whereKey($data['supplier_id'])->lockForUpdate()->firstOrFail();
            if (! $supplier->is_active || strtoupper($supplier->country ?? 'ES') !== 'ES' || $taxKey($supplier->tax_id) !== $taxKey($data['supplier_tax_id']) || CompanyProfile::count() !== 1) {
                throw ValidationException::withMessages(['supplier_id' => 'Identidad del proveedor o receptor no verificada.']);
            }
            $query = DB::table('received_invoice_candidates')->where('receiver_company_id', CompanyProfile::min('id'))->where('issuer_country', 'ES')->where('issuer_tax_id', $taxKey($data['supplier_tax_id']))->where('document_kind', 'invoice')->where('external_number', trim($data['supplier_number']));
            if ($query->exists()) {
                throw ValidationException::withMessages(['supplier_number' => 'Esta identidad ya existe en compras o gastos.']);
            }
            // A historical invoice and its posting can fall in different fiscal
            // years. Lock both in chronological order before checking returns.
            $years = FiscalYear::where(function ($query) use ($data, $accountingDate) {
                foreach (array_unique([$data['issue_date'], $accountingDate]) as $date) {
                    $query->orWhere(fn ($q) => $q->whereDate('starts_on', '<=', $date)->whereDate('ends_on', '>=', $date));
                }
            })->orderBy('starts_on')->lockForUpdate()->get();
            $yearFor = fn ($date) => $years->first(fn (FiscalYear $year) => $year->starts_on->toDateString() <= $date && $year->ends_on->toDateString() >= $date);
            $year = $yearFor($accountingDate);
            if (! $yearFor($data['issue_date']) || ! $year || $year->status !== 'open') {
                throw ValidationException::withMessages(['accounting_date' => 'El ejercicio contable no está abierto.']);
            }
            app(AccountingPeriodManager::class)->assertOpen($accountingDate);
            // The VAT book reads the registration date (declared receipt), so a
            // return already filed for the issue quarter does not block a late
            // invoice; the intake checks registration and accounting dates.
            foreach ([$accountingDate] as $date) {
                if (TaxReturn::whereIn('status', ['prepared', 'filed'])->whereDate('period_from', '<=', $date)->whereDate('period_to', '>=', $date)->lockForUpdate()->exists()) {
                    throw ValidationException::withMessages(['accounting_date' => 'Una declaración protegida requiere revisión fiscal.']);
                }
            }
            $files = [];
            if ($row->evidence) {
                $evidence = json_decode($row->evidence, true, flags: JSON_THROW_ON_ERROR);
                $storage = Storage::disk(config('filesystems.private'));
                if (! isset($evidence['path'], $evidence['sha256'], $evidence['original_name'], $evidence['mime_type'], $evidence['size'])
                    || ! str_starts_with($evidence['path'], 'historical-invoices/') || ! $storage->exists($evidence['path'])
                    || $storage->size($evidence['path']) > 10485760 || $storage->size($evidence['path']) !== (int) $evidence['size']
                    || ! hash_equals($evidence['sha256'], hash('sha256', $storage->get($evidence['path'])))) {
                    throw ValidationException::withMessages(['evidence' => 'No se puede verificar el justificante privado.']);
                }
                $files[] = collect($evidence)->only(['path', 'original_name', 'mime_type', 'size'])->all();
            }
            $batchSource = DB::table('historical_invoice_batches')->where('id', $row->batch_id)->value('source');
            // Same intake as the unified form: posting on the accounting date,
            // registration (declared receipt) defaulting to it. The other-year
            // confirmation is collected by the caller against the staging year.
            $expense = app(ReceivedInvoiceIntake::class)->registerExpense([
                'expense_category_id' => $data['expense_category_id'], 'supplier_id' => $supplier->id,
                'type' => 'invoice', 'document_number' => $data['supplier_number'], 'issuer_legal_name' => $supplier->legal_name,
                'issuer_tax_id' => $data['supplier_tax_id'], 'issuer_country' => 'ES', 'expense_date' => $data['issue_date'],
                'operation_date' => ($data['operation_date'] ?? null) ?: null, 'due_date' => ($data['due_date'] ?? null) ?: null,
                'currency_code' => 'EUR', 'tax_regime' => 'standard', 'deductible_expense_percent' => 100,
                'subtotal' => (string) array_reduce($lines, fn ($sum, $line) => $sum->plus($line['taxable_base']), BigDecimal::zero()),
                'tax_amount' => (string) array_reduce($lines, fn ($sum, $line) => $sum->plus($line['tax_amount']), BigDecimal::zero()),
                'withholding_rate' => $withholdingRate, 'withholding_amount' => $withholdingAmount,
                'notes' => $data['notes'] ?? null, 'accounting_date' => $accountingDate,
                'registered_on' => ($data['registered_on'] ?? null) ?: null, 'document_reference' => ($data['document_reference'] ?? null) ?: null,
            ], array_map(fn ($line, $index) => [
                'position' => $index + 1, 'kind' => 'vat', 'taxable_base' => $line['taxable_base'], 'tax_rate' => $line['tax_rate'],
                'tax_amount' => $line['tax_amount'], 'deductible_percent' => 100, 'deductible_amount' => $line['tax_amount'],
            ], $lines, array_keys($lines)), $files, $user->id, $batchSource === 'csv' ? 'csv' : 'form', true, true);
            DB::table('historical_invoice_rows')->where('id', $rowId)->update([
                'expense_id' => $expense->id, 'status' => 'registered', 'accounting_date' => $accountingDate,
                'confirmed_by' => $user->id, 'confirmed_at' => now(), 'updated_at' => now(),
            ]);
            AuditLog::create(['user_id' => $user->id, 'event' => 'historical_invoice_confirmed', 'auditable_type' => 'historical_invoice_row', 'auditable_id' => $rowId, 'new_values' => ['expense_id' => $expense->id, 'accounting_date' => $accountingDate]]);

            return $expense;
        });
    }

    /**
     * Template v2: the staged row already passed the intake date rules and the
     * arithmetic checks; re-validate everything under the row lock.
     *
     * @return list<array{taxable_base: string, tax_rate: string, tax_amount: string}>
     */
    private function validateV2(array $data, int $year, object $row): array
    {
        $unsupported = array_values(array_diff(array_keys($data), [...CsvReader::COLUMNS_V2, 'supplier_id', 'expense_category_id', '_staging_year']));
        if ($unsupported !== []) {
            throw ValidationException::withMessages(['row' => 'El documento contiene campos no admitidos: '.implode(', ', $unsupported).'.']);
        }
        if (json_decode($row->errors, true, flags: JSON_THROW_ON_ERROR) !== []) {
            throw ValidationException::withMessages(['row' => 'La preparación contiene incidencias pendientes de revisión.']);
        }
        $issueRule = ['required', 'date_format:Y-m-d', 'after_or_equal:'.($year === 2024 ? '2024-06-18' : $year.'-01-01'), 'before_or_equal:'.$year.'-12-31', 'before_or_equal:today'];
        Validator::make($data, [...StageInvoices::v2Rules($issueRule),
            'supplier_id' => ['required', 'integer', 'exists:suppliers,id'],
            'expense_category_id' => ['required', 'integer', 'exists:expense_categories,id'],
            'accounting_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:issue_date'],
        ])->validate();
        $lines = StageInvoices::lines($data);
        $base = BigDecimal::zero();
        $vat = BigDecimal::zero();
        foreach ($lines as $line) {
            if (! BigDecimal::of($line['taxable_base'])->multipliedBy($line['tax_rate'])->dividedBy(100, 2, RoundingMode::HALF_UP)->isEqualTo(BigDecimal::of($line['tax_amount']))) {
                throw ValidationException::withMessages(['total' => 'La cuota de una línea no coincide con su base y tipo.']);
            }
            $base = $base->plus($line['taxable_base']);
            $vat = $vat->plus($line['tax_amount']);
        }
        $withholding = BigDecimal::of($data['withholding_amount']);
        if (! $base->multipliedBy($data['withholding_rate'])->dividedBy(100, 2, RoundingMode::HALF_UP)->isEqualTo($withholding)
            || ! $base->plus($vat)->minus($withholding)->isEqualTo(BigDecimal::of($data['total']))) {
            throw ValidationException::withMessages(['total' => 'El desglose fiscal no coincide con el total.']);
        }

        return $lines;
    }
}
