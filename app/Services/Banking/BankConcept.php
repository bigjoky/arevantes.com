<?php

namespace App\Services\Banking;

use App\Models\BankTransaction;

/**
 * Readable concept for a bank movement. Norma 43 splits the bank's text into
 * fixed-width reference fields (record 22, positions 53–64 and 65–80), so the
 * stored reference reads "ADEUDO DE CU OTA…"; rebuilding it from the original
 * record restores "ADEUDO DE CUOTA…". The stored description and reference are
 * never modified: this is presentation only.
 */
class BankConcept
{
    /** AEB Cuaderno 43 common concepts (concepto común). */
    public const CATEGORIES = [
        '01' => 'Talones y reintegros',
        '02' => 'Ingresos y abonarés',
        '03' => 'Recibos y pagos domiciliados',
        '04' => 'Transferencias y traspasos',
        '05' => 'Préstamos y amortizaciones',
        '06' => 'Remesas de efectos',
        '07' => 'Suscripciones',
        '08' => 'Dividendos',
        '09' => 'Operaciones de bolsa',
        '10' => 'Gasolineras',
        '11' => 'Cajeros automáticos',
        '12' => 'Tarjetas',
        '13' => 'Operaciones con el extranjero',
        '14' => 'Devoluciones e impagados',
        '15' => 'Nóminas y seguros sociales',
        '16' => 'Timbres y corretajes',
        '17' => 'Intereses, comisiones y gastos',
        '98' => 'Anulaciones',
        '99' => 'Varios',
    ];

    /** @return array{title: string, category: ?string, detail: ?string, pattern: string} */
    public function describe(BankTransaction $transaction): array
    {
        $description = trim((string) $transaction->description);
        $code = null;
        $text = $description;
        if (preg_match('/^Concept\s+(\d{2})\/\d{3}\s*(.*)$/u', $description, $match)) {
            $code = $match[1];
            $text = trim($match[2]);
        }

        $raw = is_array($transaction->raw_data) ? $transaction->raw_data : [];
        $record = ($raw['format'] ?? null) === 'norma43' ? (string) ($raw['record_22'] ?? '') : '';
        $bankText = $record !== ''
            ? $this->squash(mb_substr($record, 52, 12).mb_substr($record, 64, 16))
            : $this->squash((string) preg_replace('/^0{6,}\s*/', '', (string) $transaction->reference));

        $title = $text !== '' ? $text : ($bankText !== '' ? $bankText : $description);

        return [
            'title' => $title,
            'category' => $code ? (self::CATEGORIES[$code] ?? null) : null,
            'detail' => $bankText !== '' && ! str_starts_with(mb_strtoupper($title), mb_strtoupper($bankText)) ? $bankText : null,
            // A rule pattern must be a literal substring of the stored description.
            'pattern' => mb_substr($text !== '' ? $text : $description, 0, 255),
        ];
    }

    private function squash(string $value): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $value));
    }
}
