<?php

namespace App\Services\HistoricalInvoices;

use App\Models\CompanyProfile;
use App\Models\ExpenseCategory;
use App\Models\Supplier;
use App\Services\Finance\ReceivedInvoiceIntake;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Preparation only: never creates an economic document, payment or journal.
 * Every staged row is confirmed later through ReceivedInvoiceIntake, the same
 * service the unified form uses.
 */
final class StageInvoices
{
    /** @param list<array{row:int, values:array<string,string>, errors:list<string>}> $rows */
    public function fromCsv(array $rows, int $userId, int $year = 2026, int $version = 1): int
    {
        if (! in_array($year, [2024, 2025, 2026], true)) {
            throw new \InvalidArgumentException('Ejercicio no admitido.');
        }
        if (! in_array($version, [1, 2], true)) {
            throw new \InvalidArgumentException('Plantilla no admitida.');
        }
        if (count($rows) > CsvReader::MAX_ROWS) {
            throw new \InvalidArgumentException('Demasiadas filas.');
        }

        return DB::transaction(function () use ($rows, $userId, $year, $version) {
            $batchId = DB::table('historical_invoice_batches')->insertGetId([
                'created_by' => $userId, 'source' => 'csv', 'template_version' => $version, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $seen = [];
            foreach ($rows as $row) {
                $data = $row['values'];
                $data['_staging_year'] = (string) $year;
                $issueRule = ['required', 'date_format:Y-m-d', 'after_or_equal:'.($year === 2024 ? '2024-06-18' : $year.'-01-01'), 'before_or_equal:'.$year.'-12-31', 'before_or_equal:today'];
                $rules = $version === 1 ? [
                    'supplier_tax_id' => ['required', 'string', 'max:32'],
                    'supplier_number' => ['required', 'string', 'max:255'],
                    'issue_date' => $issueRule,
                    'operation_date' => ['nullable', 'date_format:Y-m-d'],
                    'received_date' => ['nullable', 'date_format:Y-m-d'],
                    'due_date' => ['nullable', 'date_format:Y-m-d'],
                    'taxable_base' => ['required', 'numeric', 'min:0'],
                    'vat_rate' => ['required', 'numeric', 'between:0,100'],
                    'vat_amount' => ['required', 'numeric', 'min:0'],
                    'withholding_rate' => ['required', 'numeric', 'between:0,100'],
                    'withholding_amount' => ['required', 'numeric', 'min:0'],
                    'total' => ['required', 'numeric', 'min:0'],
                ] : self::v2Rules($issueRule);
                $validator = Validator::make($data, $rules);
                $errors = [...$row['errors'], ...$validator->errors()->all()];
                if ($version === 2 && $validator->passes()) {
                    [$data, $more] = $this->resolveV2($data);
                    $errors = [...$errors, ...$more];
                }
                $taxId = strtoupper(str_replace([' ', '-', '.'], '', trim($data['supplier_tax_id'] ?? '')));
                $number = trim($data['supplier_number'] ?? '');
                if ($taxId !== '' && $number !== '') {
                    $key = json_encode([$taxId, $number], JSON_THROW_ON_ERROR);
                    if (isset($seen[$key])) {
                        $errors[] = 'La identidad se repite en este lote; requiere revisión.';
                    }
                    $seen[$key] = true;
                    $receiver = CompanyProfile::min('id');
                    if (! $receiver || DB::table('received_invoice_candidates')->where('receiver_company_id', $receiver)->where('issuer_country', 'ES')->where('issuer_tax_id', $taxId)->where('document_kind', 'invoice')->where('external_number', $number)->exists()) {
                        $errors[] = 'Identidad existente o empresa receptora no identificada; requiere revisión.';
                    }
                }
                DB::table('historical_invoice_rows')->insert([
                    'batch_id' => $batchId, 'row_number' => $row['row'], 'status' => 'review_required',
                    'document' => json_encode($data, JSON_THROW_ON_ERROR), 'errors' => json_encode(array_values(array_unique($errors)), JSON_THROW_ON_ERROR),
                    'accounting_date' => $version === 2 && filled($data['accounting_date'] ?? null) && $errors === [] ? $data['accounting_date'] : null,
                    'created_by' => $userId, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }

            return $batchId;
        });
    }

    /** @return array<string, list<string>> */
    public static function v2Rules(array $issueRule): array
    {
        $rules = [
            'supplier_tax_id' => ['required', 'string', 'max:32'],
            'supplier_number' => ['required', 'string', 'max:255'],
            'issue_date' => $issueRule,
            'operation_date' => ['nullable', 'date_format:Y-m-d'],
            'accounting_date' => ['nullable', 'date_format:Y-m-d'],
            'registered_on' => ['nullable', 'date_format:Y-m-d'],
            'due_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:issue_date'],
            'document_reference' => ['nullable', 'string', 'max:255'],
            'expense_category' => ['required', 'string', 'max:255'],
            'withholding_rate' => ['required', 'numeric', 'between:0,100'],
            'withholding_amount' => ['required', 'numeric', 'decimal:0,2', 'min:0'],
            'total' => ['required', 'numeric', 'decimal:0,2', 'min:0'],
        ];
        foreach (CsvReader::LINE_SUFFIXES as $index => $suffix) {
            $presence = $index === 0 ? 'required' : 'nullable';
            $rules['taxable_base'.$suffix] = [$presence, 'numeric', 'decimal:0,2', 'min:0'];
            $rules['vat_rate'.$suffix] = [$index === 0 ? 'required' : 'required_with:taxable_base'.$suffix, 'nullable', 'numeric', 'between:0,100'];
            $rules['vat_amount'.$suffix] = [$index === 0 ? 'required' : 'required_with:taxable_base'.$suffix, 'nullable', 'numeric', 'decimal:0,2', 'min:0'];
        }

        return $rules;
    }

    /**
     * Applies the intake date rules and the arithmetic checks to a v2 row and
     * resolves supplier and category. Never writes anything.
     *
     * @return array{0: array<string, string>, 1: list<string>}
     */
    private function resolveV2(array $data): array
    {
        $errors = [];
        if (filled($data['accounting_date'] ?? null)) {
            try {
                $dates = app(ReceivedInvoiceIntake::class)->dates($data, true);
                // Only validated here: an empty registration date keeps following
                // the accounting date finally authorised at confirmation.
                $data['operation_date'] = $dates['operation_date'];
            } catch (ValidationException $exception) {
                $errors = [...$errors, ...collect($exception->errors())->flatten()->all()];
            }
        }
        foreach (self::lines($data) as $line) {
            $expected = BigDecimal::of($line['taxable_base'])->multipliedBy($line['tax_rate'])->dividedBy(100, 2, RoundingMode::HALF_UP);
            if (! $expected->isEqualTo(BigDecimal::of($line['tax_amount']))) {
                $errors[] = 'La cuota de una línea no coincide con su base y tipo.';
            }
        }
        $base = array_reduce(self::lines($data), fn ($sum, $line) => $sum->plus($line['taxable_base']), BigDecimal::zero());
        $vat = array_reduce(self::lines($data), fn ($sum, $line) => $sum->plus($line['tax_amount']), BigDecimal::zero());
        $withholding = BigDecimal::of($data['withholding_amount']);
        if (! $base->multipliedBy($data['withholding_rate'])->dividedBy(100, 2, RoundingMode::HALF_UP)->isEqualTo($withholding)) {
            $errors[] = 'La retención no coincide con la base y su porcentaje.';
        }
        if (! $base->plus($vat)->minus($withholding)->isEqualTo(BigDecimal::of($data['total']))) {
            $errors[] = 'El desglose fiscal no coincide con el total.';
        }
        $category = ExpenseCategory::whereRaw('lower(name) = ?', [mb_strtolower(trim($data['expense_category']))])->value('id');
        if (! $category) {
            $errors[] = 'Categoría de gasto no encontrada.';
        } else {
            $data['expense_category_id'] = (string) $category;
        }
        $taxKey = strtoupper(str_replace([' ', '-', '.'], '', trim($data['supplier_tax_id'])));
        $suppliers = Supplier::where('is_active', true)->get(['id', 'tax_id'])
            ->filter(fn (Supplier $supplier) => strtoupper(str_replace([' ', '-', '.'], '', trim($supplier->tax_id ?? ''))) === $taxKey);
        if ($suppliers->count() !== 1) {
            $errors[] = 'No hay un proveedor activo único con ese NIF.';
        } else {
            $data['supplier_id'] = (string) $suppliers->first()->id;
        }

        return [$data, $errors];
    }

    /** @return list<array{taxable_base: string, tax_rate: string, tax_amount: string}> */
    public static function lines(array $data): array
    {
        $lines = [];
        foreach (CsvReader::LINE_SUFFIXES as $suffix) {
            if (filled($data['taxable_base'.$suffix] ?? null)) {
                $lines[] = ['taxable_base' => (string) $data['taxable_base'.$suffix], 'tax_rate' => (string) $data['vat_rate'.$suffix], 'tax_amount' => (string) $data['vat_amount'.$suffix]];
            }
        }

        return $lines;
    }
}
