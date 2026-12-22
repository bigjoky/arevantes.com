<?php

namespace App\Services\Tax\Filing;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Writes the fields of an AEAT record layout as the layouts state: A and An left-aligned and blank-filled, upper case,
 * letters, digits and blanks only (vowels without accents; Ñ and Ç kept), written in ISO-8859-1; Num right-aligned and
 * zero-filled; N as Num with "N" in the first position when negative. Nothing is truncated or rounded: a value that does
 * not fit is reported. A null value writes the layout's empty content; a single blank (" ") writes blanks.
 */
final class AeatRecordWriter
{
    /** @var list<string> */
    public array $errors = [];

    /** @param  array<int, array>  $fields  @param  array<int|string, mixed>  $values  keyed by field number */
    public function record(array $fields, array $values, string $label): string
    {
        $out = '';
        foreach ($fields as $field) {
            if (($field['pos'] ?? null) === null) {
                continue;
            }
            if (strlen($out) + 1 !== $field['pos']) {
                $this->errors[] = "{$label}#{$field['n']}: position";
            }
            $value = match ($field['kind']) {
                'constant' => $field['value'],
                'reserved' => null,
                default => $values[$field['n']] ?? null,
            };
            $out .= $this->field($field, $value, "{$label}#{$field['n']}");
        }

        return $out;
    }

    public function field(array $field, mixed $value, string $label): string
    {
        $length = $field['len'];
        $numeric = in_array($field['type'], ['Num', 'N'], true);
        if ($value === null || $value === '') {
            return str_repeat($numeric && $field['kind'] !== 'reserved' ? '0' : ' ', $length);
        }
        if ($value === ' ') {
            return str_repeat(' ', $length);
        }
        if ($field['kind'] === 'constant') {
            return $this->fit((string) $value, $length, $label);
        }
        if (! $numeric) {
            // One byte per character from here on, so positions are counted as the layout counts them.
            $text = mb_convert_encoding(self::text((string) $value), 'ISO-8859-1', 'UTF-8');

            return $this->fit(($field['align'] ?? null) === 'right_zero' ? str_pad($text, $length, '0', STR_PAD_LEFT)
                : str_pad($text, $length), $length, $label);
        }
        $scale = $field['scale'] ?? 0;
        if (! preg_match('/^-?\d+(\.\d+)?$/D', (string) $value)) {
            $this->errors[] = "{$label}: not a number";

            return str_repeat('0', $length);
        }
        $number = BigDecimal::of((string) $value);
        if ($number->getScale() > $scale && ! $number->isEqualTo($number->toScale($scale, RoundingMode::DOWN))) {
            $this->errors[] = "{$label}: more than {$scale} decimals";
        }
        $negative = $number->isNegative();
        if ($negative && $field['type'] !== 'N') {
            $this->errors[] = "{$label}: negative in an unsigned field";
        }
        $digits = (string) $number->abs()->toScale($scale, RoundingMode::DOWN)->getUnscaledValue();
        $room = $negative ? $length - 1 : $length;
        if (strlen($digits) > $room) {
            $this->errors[] = "{$label}: does not fit in {$length} positions";

            return str_repeat('0', $length);
        }

        return ($negative ? 'N' : '').str_pad($digits, $room, '0', STR_PAD_LEFT);
    }

    /** Upper case, accents removed from vowels, Ñ and Ç kept; any other character becomes a blank. Still UTF-8. */
    public static function text(string $value): string
    {
        $value = mb_strtoupper(trim($value), 'UTF-8');
        $value = strtr($value, ['Á' => 'A', 'À' => 'A', 'Ä' => 'A', 'Â' => 'A', 'É' => 'E', 'È' => 'E', 'Ë' => 'E', 'Ê' => 'E',
            'Í' => 'I', 'Ì' => 'I', 'Ï' => 'I', 'Î' => 'I', 'Ó' => 'O', 'Ò' => 'O', 'Ö' => 'O', 'Ô' => 'O', 'Ú' => 'U', 'Ù' => 'U',
            'Ü' => 'U', 'Û' => 'U']);
        // "S.L." is written "SL": dots and apostrophes go; any other sign becomes a blank.
        $value = (string) preg_replace('/[.\'’`´]/u', '', $value);
        $value = (string) preg_replace('/[^A-Z0-9ÑÇ ]/u', ' ', $value);

        return trim((string) preg_replace('/ {2,}/', ' ', $value));
    }

    private function fit(string $text, int $length, string $label): string
    {
        if (strlen($text) > $length) {
            $this->errors[] = "{$label}: does not fit in {$length} positions";
        }

        return substr($text, 0, $length);
    }
}
