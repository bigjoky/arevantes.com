<?php

namespace App\Services\Tax\Filing;

use App\Models\TaxDeclarationDraft;
use Brick\Math\BigDecimal;

/**
 * Builds the file the AEAT forms import, from a draft's content and the official layout of its year. 303 and 390:
 * the "<T...>" envelope of page 0 with the pages one after another, no line breaks. 347: a declarant record and one
 * record per declared party, 500 positions each, separated by CR LF. ISO-8859-1 throughout. The developer fields of
 * page 0 (program version, developer NIF) are left blank: the company is not a software developer entity.
 */
final class DeclarationFile
{
    /** @return array{bytes: string, errors: list<string>, name: string} */
    public function build(TaxDeclarationDraft $draft): array
    {
        $layout = AeatLayout::for($draft->model, (int) $draft->fiscal_year);
        if (! $layout) {
            return ['bytes' => '', 'errors' => ['layout_not_available'], 'name' => ''];
        }
        $writer = new AeatRecordWriter;
        $content = $draft->content;
        $bytes = $draft->model === '347' ? $this->model347($layout, $content, $draft, $writer) : $this->envelope($layout, $content, $draft, $writer);
        $nif = $content['fields'][$draft->model === '347' ? 'R1#4' : ($draft->model === '303' ? 'DP30301#7' : 'Pág. 1#7')]['value'] ?? 'SINNIF';

        return ['bytes' => $bytes, 'errors' => $writer->errors,
            'name' => "{$draft->model}_{$draft->fiscal_year}_{$draft->period}_{$nif}_v{$draft->version}.txt"];
    }

    private function envelope(array $layout, array $content, TaxDeclarationDraft $draft, AeatRecordWriter $writer): string
    {
        $values = [];
        foreach ($content['fields'] ?? [] as $key => $field) {
            [$page, $n] = explode('#', $key);
            $values[$page][(int) $n] = $field['value'];
        }
        $pages = '';
        foreach ($layout['writable'] as $page) {
            $filled = array_filter($values[$page] ?? [], fn ($value) => $value !== null && $value !== '' && $value !== ' '
                && ! (is_numeric($value) && BigDecimal::of((string) $value)->isZero()));
            if (in_array($page, $layout['required'], true) || $filled !== []) {
                $pages .= $writer->record($layout['pages'][$page], $values[$page] ?? [], $page);
            }
        }
        $header = $writer->record($layout['pages'][$layout['header']], [4 => (string) $draft->fiscal_year, 5 => $draft->period], $layout['header']);

        return $header.$pages."</T{$draft->model}0{$draft->fiscal_year}{$draft->period}0000>";
    }

    private function model347(array $layout, array $content, TaxDeclarationDraft $draft, AeatRecordWriter $writer): string
    {
        $header = [];
        foreach ($content['fields'] ?? [] as $key => $field) {
            $header[(int) explode('#', $key)[1]] = $field['value'];
        }
        // Declaration identifier: "347" followed by the year and the draft version, 13 digits.
        $header[9] = '347'.$draft->fiscal_year.sprintf('%06d', $draft->version);
        $records = [$writer->record($layout['pages']['R1'], $header, 'R1')];
        foreach ($content['records'] ?? [] as $index => $record) {
            $signed = function (?string $amount): array {
                if ($amount === null) {
                    return [' ', null];
                }
                $value = BigDecimal::of($amount);

                return [$value->isNegative() ? 'N' : ' ', (string) $value->abs()];
            };
            $values = [3 => (string) $draft->fiscal_year, 4 => $header[4] ?? null, 5 => $record['declared_tax_id'],
                6 => $record['representative_tax_id'] ?? null, 7 => $record['name'], 9 => $record['province_code'],
                10 => $record['country_code'] ?? null, 12 => $record['operation_key'],
                16 => $record['lease_premises'] ? 'X' : ' ', 17 => $record['cash_amount'] ?? null,
                20 => ($record['cash_amount'] ?? null) !== null ? (string) ($record['cash_year'] ?? $draft->fiscal_year) : null,
                38 => $record['cash_basis'] ? 'X' : ' ', 39 => $record['reverse_charge'] ? 'X' : ' ', 40 => $record['customs_deposit'] ? 'X' : ' '];
            [$values[13], $values[14]] = $signed($record['annual_amount']);
            foreach ([1 => 21, 2 => 25, 3 => 29, 4 => 33] as $quarter => $sign) {
                [$values[$sign], $values[$sign + 1]] = $signed($record["q{$quarter}_amount"] ?? null);
            }
            $records[] = $writer->record($layout['pages']['R2'], $values, 'R2.'.($index + 1));
        }

        return implode("\r\n", $records)."\r\n";
    }
}
