<?php

namespace App\Services\Tax\Filing;

use App\Models\FiledTaxDeclaration;
use App\Models\TaxDeclarationExport;
use App\Services\Tax\Model303Design;
use App\Services\Tax\Model347Design;
use App\Services\Tax\Model390Design;
use Brick\Math\BigDecimal;

/**
 * The boxes a filing records (as FiledDeclarationRegistry names them), read from an exported file, and the comparison
 * of a recorded filing with the file it was imported from. Read-only. A box the file does not hold stays absent.
 */
final class DeclarationFileBoxes
{
    /** @return array{boxes: array<string, string>, records: list<array>, errors: list<string>} */
    public function fromExport(TaxDeclarationExport $export): array
    {
        $draft = $export->draft;
        $layout = AeatLayout::for($draft->model, (int) $draft->fiscal_year);
        $bytes = $export->contents();
        if (! $layout || ! hash_equals($export->sha256, hash('sha256', $bytes))) {
            return ['boxes' => [], 'records' => [], 'errors' => ['file_altered_or_missing']];
        }
        $reader = new AeatRecordReader;
        $read = $reader->read($draft->model, $layout, $bytes);
        $boxes = match ($draft->model) {
            '303' => $this->boxes303($layout, $read['fields'], (int) $draft->fiscal_year, $draft->period, $draft->filing_kind),
            '390' => $this->boxes390($layout, $read['fields'], (int) $draft->fiscal_year),
            default => $this->boxes347($read['fields']),
        };

        return ['boxes' => $boxes, 'records' => $draft->model === '347' ? $this->records347($read['records']) : [], 'errors' => $reader->errors];
    }

    /**
     * Box by box: "matches", "differs" or "not_declared" (the file holds a non-zero amount the receipt does not show).
     *
     * @return array{state: string, differences: list<array{box: string, filed: ?string, file: ?string, status: string}>}
     */
    public function compare(FiledTaxDeclaration $filing): array
    {
        $export = $filing->export;
        if (! $export) {
            return ['state' => 'no_file', 'differences' => []];
        }
        $file = $this->fromExport($export);
        if ($file['errors'] !== []) {
            return ['state' => 'file_unreadable', 'differences' => []];
        }
        $filed = $filing->boxes ?? [];
        $differences = [];
        foreach (array_unique([...array_keys($filed), ...array_keys($file['boxes'])]) as $box) {
            $box = (string) $box;
            $a = $filed[$box] ?? null;
            $b = $file['boxes'][$box] ?? null;
            $status = match (true) {
                $a === null && ($b === null || BigDecimal::of($b)->isZero()) => null,
                $a === null => 'not_declared',
                $b === null => BigDecimal::of($a)->isZero() ? null : 'differs',
                BigDecimal::of($a)->isEqualTo(BigDecimal::of($b)) => null,
                default => 'differs',
            };
            if ($status) {
                $differences[] = ['box' => $box, 'filed' => $a, 'file' => $b, 'status' => $status];
            }
        }
        usort($differences, fn ($x, $y) => strnatcmp($x['box'], $y['box']));

        return ['state' => $differences === [] ? 'matches' : 'differs', 'differences' => $differences];
    }

    private function boxes303(array $layout, array $fields, int $year, string $period, string $kind): array
    {
        $quarter = Model303Design::designQuarter($year, $period) ?? 0;
        $boxes = [];
        foreach (Model303Design::declaredBoxes($year, $quarter, $kind) as $box) {
            $key = AeatLayout::boxKey($layout, (string) $box);
            if ($key && ($fields[$key] ?? null) !== null) {
                $boxes[(string) $box] = $this->amount($fields[$key]);
            }
        }

        return $boxes;
    }

    private function boxes390(array $layout, array $fields, int $year): array
    {
        $byBox = [];
        foreach ($layout['writable'] as $page) {
            foreach ($layout['pages'][$page] as $field) {
                $value = $fields["{$page}#{$field['n']}"] ?? null;
                if (isset($field['box']) && $value !== null && is_numeric($value)) {
                    // A box repeated in several pages keeps its first non-zero amount.
                    $current = $byBox[$field['box']] ?? null;
                    if ($current === null || BigDecimal::of($current)->isZero()) {
                        $byBox[$field['box']] = $value;
                    }
                }
            }
        }
        $boxes = [];
        foreach (Model390Design::declaredBoxes($year) as $box) {
            if (isset($byBox[$box])) {
                $boxes[$box] = $this->amount($byBox[$box]);
            }
        }

        return $boxes;
    }

    private function boxes347(array $fields): array
    {
        $signed = fn (?string $sign, ?string $amount) => $amount === null ? null
            : $this->amount(($sign === 'N' ? '-' : '').$amount);
        $boxes = ['declared_count' => $fields['R1#13'] ?? null, 'annual_total' => $signed($fields['R1#14'] ?? null, $fields['R1#15'] ?? null),
            'property_count' => $fields['R1#16'] ?? null, 'property_total' => $signed($fields['R1#17'] ?? null, $fields['R1#18'] ?? null)];
        $boxes['declared_count'] = $boxes['declared_count'] === null ? null : $this->amount($boxes['declared_count']);
        $boxes['property_count'] = $boxes['property_count'] === null ? null : $this->amount($boxes['property_count']);

        return array_filter(array_intersect_key($boxes, array_flip(Model347Design::SUMMARY_BOXES)), fn ($value) => $value !== null);
    }

    /** Declared-party records in the shape FiledDeclarationRegistry stores them. */
    private function records347(array $records): array
    {
        $signed = fn (?string $sign, ?string $amount) => $amount === null ? null : $this->amount(($sign === 'N' ? '-' : '').$amount);

        return array_map(fn (array $record) => [
            'declared_tax_id' => $record[5] ?? null, 'representative_tax_id' => $record[6] ?? null, 'name' => $record[7] ?? null,
            'province_code' => $record[9] ?? null, 'country_code' => $record[10] ?? null, 'operation_key' => $record[12] ?? null,
            'lease_premises' => ($record[16] ?? null) === 'X', 'cash_basis' => ($record[38] ?? null) === 'X',
            'reverse_charge' => ($record[39] ?? null) === 'X', 'customs_deposit' => ($record[40] ?? null) === 'X',
            'annual_amount' => $signed($record[13] ?? null, $record[14] ?? null),
            'q1_amount' => $signed($record[21] ?? null, $record[22] ?? null), 'q2_amount' => $signed($record[25] ?? null, $record[26] ?? null),
            'q3_amount' => $signed($record[29] ?? null, $record[30] ?? null), 'q4_amount' => $signed($record[33] ?? null, $record[34] ?? null),
            'cash_amount' => isset($record[17]) && ! BigDecimal::of($record[17])->isZero() ? $this->amount($record[17]) : null,
            'cash_year' => isset($record[20]) && $record[20] !== '0' ? $record[20] : null,
        ], $records);
    }

    private function amount(string $value): string
    {
        return (string) BigDecimal::of($value)->toScale(2);
    }
}
