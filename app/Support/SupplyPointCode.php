<?php

namespace App\Support;

/**
 * Código Universal del Punto de Suministro (CUPS) y Código de Autoconsumo (CAU).
 *
 * CUPS: «ES», 16 dígitos y 2 letras de control, más 2 caracteres opcionales del
 * punto frontera. CAU: un CUPS seguido de «A» y 3 dígitos.
 */
final class SupplyPointCode
{
    private const CONTROL_LETTERS = 'TRWAGMYFPDXBNJZSQVHLCKE';

    public static function normalize(?string $value): ?string
    {
        $normalized = strtoupper((string) preg_replace('/[\s\-.]+/u', '', (string) $value));

        return $normalized === '' ? null : $normalized;
    }

    public static function isCups(?string $value): bool
    {
        if (! preg_match('/^ES(\d{16})([A-Z]{2})(\d[A-Z])?$/', self::normalize($value) ?? '', $parts)) {
            return false;
        }
        $rest = (int) $parts[1] % 529;

        return self::CONTROL_LETTERS[intdiv($rest, 23)].self::CONTROL_LETTERS[$rest % 23] === $parts[2];
    }

    public static function isCau(?string $value): bool
    {
        return (bool) preg_match('/^(ES.+)A\d{3}$/', self::normalize($value) ?? '', $parts) && self::isCups($parts[1]);
    }
}
