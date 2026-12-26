<?php

namespace App\Support\Documents;

use Illuminate\Validation\ValidationException;

/**
 * IVA de una línea de compra: el calculado o, si se indica, el impreso en la factura.
 * Solo admite la diferencia de redondeo del proveedor; otra cuota exige corregir base o tipo.
 */
class DocumentaryVat
{
    public const TOLERANCE_CENTS = 2;

    /** @return array<string, array<int, string>> */
    public static function rules(string $prefix = 'lines'): array
    {
        return ["{$prefix}.*.tax_amount" => ['sometimes', 'nullable', 'numeric', 'min:0', 'decimal:0,2']];
    }

    public static function calculated(float $base, float $percent): float
    {
        return round($base * $percent / 100, 2);
    }

    public static function resolve(float $base, float $percent, mixed $documentary, string $field): float
    {
        $calculated = self::calculated($base, $percent);
        if ($documentary === null || $documentary === '') {
            return $calculated;
        }
        if (! self::rounds($calculated, (float) $documentary)) {
            throw ValidationException::withMessages([$field => __('The invoice VAT can only differ by up to 2 cents from the calculated :amount €. Review the price or the VAT rate.', ['amount' => number_format($calculated, 2, ',', '.')])]);
        }

        return round((float) $documentary, 2);
    }

    /** VAT already stored for the same base: kept when it is the supplier's rounding, recalculated otherwise. */
    public static function kept(float $base, float $percent, mixed $stored): float
    {
        $calculated = self::calculated($base, $percent);

        return self::rounds($calculated, (float) $stored) ? round((float) $stored, 2) : $calculated;
    }

    private static function rounds(float $calculated, float $documentary): bool
    {
        $difference = abs((int) round($documentary * 100) - (int) round($calculated * 100));

        return $difference <= ($calculated > 0 ? self::TOLERANCE_CENTS : 0);
    }
}
