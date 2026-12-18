<?php

namespace App\Services\Tax\Filing;

use Brick\Math\BigDecimal;

/**
 * Reads a filing file back with the same official layout that wrote it, so a review shows exactly what the AEAT form
 * will import. 303 and 390: the "<T...>" envelope with its pages one after another. 347: a declarant record and one
 * record per declared party, separated by CR LF. Constants are checked; anything that does not match the layout is
 * reported, never guessed. Numbers come back as plain decimals ("-123.45"); blank numeric fields and texts as null.
 */
final class AeatRecordReader
{
    /** @var list<string> */
    public array $errors = [];

    /**
     * Fields keyed "page#number"; records only for the 347 (its declared parties, keyed by field number).
     *
     * @return array{fields: array<string, ?string>, pages: list<string>, records: list<array<int, ?string>>}
     */
    public function read(string $model, array $layout, string $bytes): array
    {
        $this->errors = [];

        return $model === '347' ? $this->model347($layout, $bytes) : $this->envelope($model, $layout, $bytes);
    }

    /**
     * Fields of a draft that the file does not hold as saved (layout keys), after the writer's own normalisation:
     * upper-case texts without signs, amounts at the field's scale, blank numbers as zero.
     *
     * @return list<string>
     */
    public static function differences(array $layout, array $savedFields, array $readFields): array
    {
        $fields = [];
        foreach ($layout['pages'] as $page => $definitions) {
            foreach ($definitions as $field) {
                $fields["{$page}#{$field['n']}"] = $field;
            }
        }
        $differences = [];
        foreach ($savedFields as $key => $saved) {
            $field = $fields[$key] ?? null;
            $value = $saved['value'] ?? null;
            if (! $field || in_array($field['kind'], ['constant', 'reserved'], true)) {
                continue;
            }
            $read = $readFields[$key] ?? null;
            if (in_array($field['type'], ['Num', 'N'], true)) {
                $same = BigDecimal::of(is_numeric($value) ? (string) $value : '0')->isEqualTo(BigDecimal::of($read ?? '0'));
            } else {
                $same = AeatRecordWriter::text((string) $value) === (string) $read;
            }
            if (! $same) {
                $differences[] = $key;
            }
        }

        return $differences;
    }

    private function envelope(string $model, array $layout, string $bytes): array
    {
        $headerPage = $layout['pages'][$layout['header']];
        $headerLength = $this->length($headerPage);
        $fields = $this->fields($headerPage, substr($bytes, 0, $headerLength), $layout['header']);
        $year = $fields["{$layout['header']}#4"] ?? '';
        $period = $fields["{$layout['header']}#5"] ?? ($layout['pages'][$layout['header']][4]['value'] ?? '');
        $closing = "</T{$model}0{$year}{$period}0000>";
        if (! str_ends_with($bytes, $closing)) {
            $this->errors[] = 'envelope: closing tag';
        }
        $body = substr($bytes, $headerLength, strlen($bytes) - $headerLength - strlen($closing));
        $pages = [];
        foreach ($layout['writable'] as $page) {
            $prefix = $this->prefix($layout['pages'][$page]);
            if ($prefix === '' || ! str_starts_with($body, $prefix)) {
                continue;
            }
            $length = $this->length($layout['pages'][$page]);
            $fields += $this->fields($layout['pages'][$page], substr($body, 0, $length), $page);
            $body = (string) substr($body, $length);
            $pages[] = $page;
        }
        if ($body !== '') {
            $this->errors[] = 'envelope: '.strlen($body).' bytes do not belong to any writable page';
        }

        return ['fields' => $fields, 'pages' => $pages, 'records' => []];
    }

    private function model347(array $layout, string $bytes): array
    {
        $lines = explode("\r\n", $bytes);
        if (end($lines) === '') {
            array_pop($lines);
        }
        $declarant = array_shift($lines) ?? '';
        $fields = $this->fields($layout['pages']['R1'], $declarant, 'R1');
        $records = [];
        foreach ($lines as $index => $line) {
            $values = [];
            foreach ($this->fields($layout['pages']['R2'], $line, 'R2.'.($index + 1)) as $key => $value) {
                $values[(int) explode('#', $key)[1]] = $value;
            }
            $records[] = $values;
        }

        return ['fields' => $fields, 'pages' => ['R1'], 'records' => $records];
    }

    /** @return array<string, ?string> */
    private function fields(array $definitions, string $record, string $label): array
    {
        if (strlen($record) !== $this->length($definitions)) {
            $this->errors[] = "{$label}: length ".strlen($record);
        }
        $values = [];
        foreach ($definitions as $field) {
            if (($field['pos'] ?? null) === null) {
                continue;
            }
            $raw = (string) substr($record, $field['pos'] - 1, $field['len']);
            if ($field['kind'] === 'constant') {
                if ($raw !== (string) $field['value']) {
                    $this->errors[] = "{$label}#{$field['n']}: constant";
                }

                continue;
            }
            if ($field['kind'] === 'reserved') {
                continue;
            }
            $values[preg_replace('/\.\d+$/', '', $label)."#{$field['n']}"] = $this->value($field, $raw, "{$label}#{$field['n']}");
        }

        return $values;
    }

    private function value(array $field, string $raw, string $label): ?string
    {
        if (in_array($field['type'], ['Num', 'N'], true)) {
            if (trim($raw) === '') {
                return null;
            }
            $negative = $field['type'] === 'N' && str_starts_with($raw, 'N');
            $digits = $negative ? substr($raw, 1) : $raw;
            if (! ctype_digit($digits)) {
                $this->errors[] = "{$label}: not a number";

                return null;
            }
            $number = BigDecimal::ofUnscaledValue($digits, $field['scale'] ?? 0);

            return (string) ($negative ? $number->negated() : $number);
        }
        $text = rtrim(mb_convert_encoding($raw, 'UTF-8', 'ISO-8859-1'));
        if (($field['align'] ?? null) === 'right_zero') {
            // Written right-aligned with leading zeros: a Spanish NIF has nine characters.
            $text = strlen($text) > 9 && ltrim(substr($text, 0, -9), '0') === '' ? substr($text, -9) : $text;
        }

        return $text === '' ? null : $text;
    }

    private function prefix(array $definitions): string
    {
        $prefix = '';
        foreach ($definitions as $field) {
            if ($field['kind'] !== 'constant') {
                break;
            }
            $prefix .= $field['value'];
        }

        return $prefix;
    }

    private function length(array $definitions): int
    {
        $length = 0;
        foreach ($definitions as $field) {
            if (($field['pos'] ?? null) !== null) {
                $length = max($length, $field['pos'] + $field['len'] - 1);
            }
        }

        return $length;
    }
}
