<?php

namespace App\Services\Tax;

use Brick\Math\BigDecimal;
use Illuminate\Validation\ValidationException;

/**
 * Official 347 design. The AEAT publishes one record layout, "Ejercicio 2025 y siguientes" (consulted 04/12/2026); no
 * layout is published for 2024 alone, so 2024 is read against it as provisional and kept for history only. Thresholds
 * come from art. 33.1 and 34.1.h RGAT (RD 1065/2007): 3,005.06 euros a year per party and key, cash above 6,000 euros.
 */
final class Model347Design
{
    public const SOURCE = 'https://sede.agenciatributaria.gob.es/static_files/Sede/Disenyo_registro/DR_300_399/archivos/347.pdf';

    public const SOURCE_SHA256 = '14583ea5ee04441356c4572d30630d46bfe0818366e575ac186370dd3fe38361';

    public const THRESHOLD = '3005.06';

    public const CASH_THRESHOLD = '6000.00';

    /** "C" adds records omitted from an earlier filing of the year; "S" replaces one earlier filing completely. */
    public const FILING_KINDS = ['original', 'complementary', 'substitute'];

    /** Operation keys of the declared-party record (position 82). */
    public const KEYS = ['A', 'B', 'C', 'D', 'E', 'F', 'G'];

    /** Summary of the declarant record (type 1), positions 136-185. */
    public const SUMMARY_BOXES = ['declared_count', 'annual_total', 'property_count', 'property_total'];

    /** Record flags, positions 100, 281, 282 and 283; each one keeps the operations in a record of their own. */
    public const FLAGS = ['lease_premises', 'cash_basis', 'reverse_charge', 'customs_deposit'];

    public static function for(int $year): ?array
    {
        if (! in_array($year, [2024, 2025, 2026], true)) {
            return null;
        }

        return ['year' => $year, 'version' => '347-2025-siguientes', 'source' => self::SOURCE, 'source_sha256' => self::SOURCE_SHA256,
            'provisional' => $year < 2025, 'filing_kinds' => self::FILING_KINDS, 'keys' => self::KEYS,
            'threshold' => self::THRESHOLD, 'cash_threshold' => self::CASH_THRESHOLD];
    }

    /** A Spanish NIF (DNI, NIE, K/L/M or entity), uppercased and without separators or "ES" prefix; null otherwise. */
    public static function spanishTaxId(?string $value): ?string
    {
        $clean = strtoupper((string) preg_replace('/[\s.\-]/', '', (string) $value));
        if (strlen($clean) === 11 && str_starts_with($clean, 'ES')) {
            $clean = substr($clean, 2);
        }

        return preg_match('/^(\d{8}[A-Z]|[XYZKLM]\d{7}[A-Z]|[ABCDEFGHJNPQRSUVW]\d{7}[0-9A-J])$/D', $clean) ? $clean : null;
    }

    /**
     * Province code (positions 77-78) from a Spanish postal code: its first two digits are the province code of the
     * official list (01-52). Confirmed by the user on 04/12/2026 as the criterion, since the customer file has no code.
     */
    public static function provinceFromPostalCode(?string $postalCode): ?string
    {
        $postalCode = trim((string) $postalCode);
        if (! preg_match('/^\d{5}$/D', $postalCode)) {
            return null;
        }
        $code = (int) substr($postalCode, 0, 2);

        return $code >= 1 && $code <= 52 ? substr($postalCode, 0, 2) : null;
    }

    /**
     * Declared-party records typed from a receipt, validated against the layout only: amounts with two decimals,
     * signed where the layout has a sign. Nothing is completed or derived.
     *
     * @return list<array<string, mixed>>
     */
    public static function records(mixed $records, int $year): array
    {
        if (! is_array($records) || $records === []) {
            self::fail('records', 'Type at least one declared-party record from the receipt.');
        }
        $clean = [];
        $keys = [];
        foreach (array_values($records) as $index => $record) {
            $field = fn (string $name) => "records.{$index}.{$name}";
            if (! is_array($record)) {
                self::fail("records.{$index}", 'Each record must be a declared-party record.');
            }
            $taxId = self::spanishTaxId($record['declared_tax_id'] ?? null);
            if (! $taxId) {
                self::fail($field('declared_tax_id'), 'Only Spanish tax IDs are recorded in a declared-party record.');
            }
            $representative = filled($record['representative_tax_id'] ?? null) ? self::spanishTaxId($record['representative_tax_id']) : null;
            if (filled($record['representative_tax_id'] ?? null) && ! $representative) {
                self::fail($field('representative_tax_id'), 'Only Spanish tax IDs are recorded in a declared-party record.');
            }
            $name = trim((string) ($record['name'] ?? ''));
            if ($name === '' || mb_strlen($name) > 40) {
                self::fail($field('name'), 'Enter the name exactly as declared (40 characters maximum).');
            }
            $province = (string) ($record['province_code'] ?? '');
            $country = filled($record['country_code'] ?? null) ? strtoupper((string) $record['country_code']) : null;
            $validProvince = preg_match('/^\d{2}$/D', $province) && ((int) $province >= 1 && (int) $province <= 52 || $province === '99');
            if (! $validProvince || ($province === '99') !== ($country !== null) || ($country !== null && ! preg_match('/^[A-Z]{2}$/D', $country))) {
                self::fail($field('province_code'), 'Enter a province code from the official list, or 99 with the country code.');
            }
            $key = (string) ($record['operation_key'] ?? '');
            if (! in_array($key, self::KEYS, true)) {
                self::fail($field('operation_key'), 'The operation key does not exist in the official design.');
            }
            $flags = [];
            foreach (self::FLAGS as $flag) {
                $flags[$flag] = filter_var($record[$flag] ?? false, FILTER_VALIDATE_BOOLEAN);
            }
            $amount = fn (string $name, bool $required, bool $signed) => self::amount($record[$name] ?? null, $field($name), $required, $signed);
            $cashYear = (int) ($record['cash_year'] ?? $year);
            if ($cashYear < 2000 || $cashYear > $year) {
                self::fail($field('cash_year'), 'The year of the cash operations cannot be later than the fiscal year.');
            }
            $row = ['declared_tax_id' => $taxId, 'representative_tax_id' => $representative, 'name' => $name,
                'province_code' => $province, 'country_code' => $country, 'operation_key' => $key, ...$flags,
                'annual_amount' => $amount('annual_amount', true, true),
                'q1_amount' => $amount('q1_amount', false, true), 'q2_amount' => $amount('q2_amount', false, true),
                'q3_amount' => $amount('q3_amount', false, true), 'q4_amount' => $amount('q4_amount', false, true),
                'cash_amount' => $amount('cash_amount', false, false), 'cash_year' => $cashYear,
                'property_transfer_amount' => $amount('property_transfer_amount', false, true),
                'cash_basis_amount' => $amount('cash_basis_amount', false, true)];
            $identity = implode('|', [$taxId, $key, ...array_map('intval', $flags), $cashYear]);
            if (isset($keys[$identity])) {
                self::fail($field('declared_tax_id'), 'The receipt shows this party only once per key, flags and year.');
            }
            $keys[$identity] = true;
            $clean[] = $row;
        }

        return $clean;
    }

    private static function amount(mixed $value, string $field, bool $required, bool $signed): ?string
    {
        if ($value === null || $value === '') {
            if ($required) {
                self::fail($field, 'This field is required to record a filed declaration.');
            }

            return null;
        }
        if (! is_string($value) && ! is_int($value) || ! preg_match($signed ? '/^-?\d{1,13}(\.\d{1,2})?$/D' : '/^\d{1,13}(\.\d{1,2})?$/D', (string) $value)) {
            self::fail($field, 'Enter an amount with at most two decimals.');
        }

        return (string) BigDecimal::of((string) $value)->toScale(2);
    }

    private static function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => __($message)]);
    }
}
