<?php

namespace App\Support;

/**
 * Referencia catastral española (20 caracteres): 14 de la parcela,
 * 4 del inmueble y 2 caracteres de control calculados según el Catastro.
 */
final class CadastralReference
{
    private const WEIGHTS = [13, 15, 12, 5, 4, 17, 9, 21, 3, 7, 1];

    private const CONTROL_LETTERS = 'MQWERTYUIOPASDFGHJKLBZX';

    public static function normalize(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $normalized = strtoupper((string) preg_replace('/[\s\-.\/]+/u', '', $value));

        return $normalized === '' ? null : $normalized;
    }

    public static function isValid(?string $value): bool
    {
        $reference = self::normalize($value);
        if ($reference === null || ! preg_match('/^[0-9A-Z]{20}$/', $reference)) {
            return false;
        }

        return self::controlCharacters($reference) === substr($reference, 18, 2);
    }

    /** Presentación legible: parcela · inmueble · control. */
    public static function format(?string $value): ?string
    {
        $reference = self::normalize($value);
        if ($reference === null || strlen($reference) !== 20) {
            return $reference;
        }

        return substr($reference, 0, 14).' '.substr($reference, 14, 4).' '.substr($reference, 18, 2);
    }

    private static function controlCharacters(string $reference): string
    {
        $cargo = substr($reference, 14, 4);
        $control = '';
        foreach ([substr($reference, 0, 7).$cargo, substr($reference, 7, 7).$cargo] as $chunk) {
            $sum = 0;
            foreach (str_split($chunk) as $position => $character) {
                $value = ctype_digit($character) ? (int) $character : ($character <= 'N' ? ord($character) - 64 : ord($character) - 63);
                $sum = ($sum + $value * self::WEIGHTS[$position]) % 23;
            }
            $control .= self::CONTROL_LETTERS[$sum];
        }

        return $control;
    }
}
