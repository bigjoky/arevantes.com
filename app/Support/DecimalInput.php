<?php

namespace App\Support;

/**
 * Normaliza importes escritos a mano («997,52», «1.234,56», «997.52») al formato
 * con punto decimal que esperan la validación numérica y la base de datos.
 */
class DecimalInput
{
    public static function normalize(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        $value = str_replace(["\u{00A0}", "\u{202F}", ' ', '€'], '', trim($value));

        if (str_contains($value, ',') && str_contains($value, '.')) {
            return strrpos($value, ',') > strrpos($value, '.')
                ? str_replace(',', '.', str_replace('.', '', $value))
                : str_replace(',', '', $value);
        }

        if (str_contains($value, ',')) {
            return substr_count($value, ',') === 1 ? str_replace(',', '.', $value) : $value;
        }

        if (substr_count($value, '.') > 1) {
            return str_replace('.', '', $value);
        }

        return $value;
    }
}
