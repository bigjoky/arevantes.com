<?php

namespace App\Services\Tax;

use App\Models\CompanyProfile;
use App\Models\FiledTaxDeclaration;
use App\Models\TaxReturn;
use App\Services\Tax\Filing\DeclarationFileBoxes;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\Storage;

/**
 * Read-only, box-by-box comparison of a filed 303 with what the ERP calculates today and with its own settlement.
 * Never writes, never fills a box the ERP does not calculate and never reports "matches" without both amounts.
 */
final class FiledDeclarationReconciliation
{
    /** Formulas stated by the cited instructions; boxes left blank on the form count as zero. */
    private const FORMULAS = [
        // DR303e24v200, DR303e25 and DR303e26v101: "( [66] + [77] - [78] + [68] + [108] ) [69]"; DR303e24 has no 108,
        // which is not declarable there and so always counts as zero.
        ['rule' => '69 = 66 + 77 - 78 + 68 + 108', 'result' => '69', 'required' => ['66'], 'terms' => ['66' => 1, '77' => 1, '78' => -1, '68' => 1, '108' => 1], 'special_payment' => null],
        ['rule' => '71 = 69 - 70 + 109', 'result' => '71', 'required' => ['69'], 'terms' => ['69' => 1, '70' => -1, '109' => 1], 'special_payment' => false],
        // Record layout DR303e26v101: "Resultado ( [69] - [70] + [109] - [112] ) [71]" where box 112 exists.
        ['rule' => '71 = 69 - 70 + 109 - 112', 'result' => '71', 'required' => ['69'], 'terms' => ['69' => 1, '70' => -1, '109' => 1, '112' => -1], 'special_payment' => true],
        ['rule' => '87 = 110 - 78', 'result' => '87', 'required' => ['110'], 'terms' => ['110' => 1, '78' => -1], 'special_payment' => null],
    ];

    /** The current filing of the period compared with the ERP; null when nothing is recorded for the period. */
    public function forPeriod(int $companyId, int $year, string $period): ?array
    {
        $filing = FiledDeclarationRegistry::current($companyId, $year, $period);
        if (! $filing) {
            return null;
        }
        $quarterly = $filing->periodicity === 'quarterly';
        $projection = $quarterly ? app(Model303Projection::class)->make($year, (int) $period[0])['preview']
            : app(Model303Projection::class)->month($year, (int) $period)['preview'];
        // ERP settlements are quarterly only; a monthly filing has none to compare with.
        $saved = $quarterly ? TaxReturn::where(['tax_type' => 'vat', 'year' => $year, 'quarter' => (int) $period[0]])->first() : null;

        return $this->make($filing, $projection, $saved);
    }

    public function make(FiledTaxDeclaration $filing, array $projection, ?TaxReturn $saved): array
    {
        $declared = $filing->boxes;
        $erp = Model303Preview::boxes($projection);
        $rows = [];
        foreach (array_keys($erp) as $box) {
            $rows[] = $this->row((string) $box, $declared[$box] ?? null, $erp[$box], true);
        }
        foreach ($declared as $box => $value) {
            if (! array_key_exists($box, $erp)) {
                $rows[] = $this->row((string) $box, $value, null, false);
            }
        }
        usort($rows, fn ($a, $b) => strnatcmp($a['box'], $b['box']));
        $current = Model303Design::forPeriod((int) $filing->fiscal_year, $filing->period);

        return [
            'filing' => ['id' => $filing->id, 'period' => $filing->period, 'periodicity' => $filing->periodicity, 'kind' => $filing->filing_kind, 'receipt_number' => $filing->receipt_number,
                'filed_on' => $filing->filed_on->toDateString(), 'design_version' => $filing->design_version,
                'corrects_filing_id' => $filing->corrects_filing_id],
            'design_current' => $current !== null && $current['version'] === $filing->design_version
                && ($projection['version'] ?? null) === $filing->design_version,
            'receipt' => $this->receipt($filing),
            // Against the Arevantes file it was imported from: any difference keeps the filing from matching.
            'file' => app(DeclarationFileBoxes::class)->compare($filing),
            'boxes' => $rows,
            'settlement' => $filing->periodicity === 'monthly'
                ? ['available' => false, 'state' => 'monthly_settlement_unavailable', 'box' => '46']
                : $this->settlement($saved, $declared['46'] ?? null),
            'internal_checks' => array_values(array_map(fn ($formula) => $this->formula($formula, $declared), array_filter(self::FORMULAS,
                fn ($formula) => $formula['special_payment'] === null || $formula['special_payment'] === (bool) ($current['special_payment_box'] ?? false)))),
            'census_checks' => app(Model303CensusRules::class)->check(CompanyProfile::find($filing->company_profile_id),
                (int) $filing->fiscal_year, $declared),
            'pending' => ['issued' => count($projection['pendingIssued'] ?? []), 'received' => count($projection['pendingReceived'] ?? []),
                'zero_rate' => $projection['zero_rate']['documents'] ?? 0],
            'ready' => false,
        ];
    }

    public function row(string $box, ?string $declared, mixed $erp, bool $calculated): array
    {
        $erpAmount = $erp === null ? null : BigDecimal::ofUnscaledValue((int) round((float) $erp * 100), 2);
        $declaredAmount = $declared === null ? null : BigDecimal::of($declared)->toScale(2);
        $status = match (true) {
            ! $calculated => 'erp_not_calculated',
            $declaredAmount === null && $erpAmount === null => 'no_data',
            $declaredAmount === null => 'not_declared',
            $erpAmount === null => 'erp_no_candidates',
            $declaredAmount->isEqualTo($erpAmount) => 'matches',
            default => 'differs',
        };

        return ['box' => $box, 'declared' => $declaredAmount ? (string) $declaredAmount : null,
            'erp' => $erpAmount ? (string) $erpAmount : null,
            'difference' => $status === 'differs' || $status === 'matches' ? (string) $erpAmount->minus($declaredAmount) : null,
            'status' => $status];
    }

    /** The ERP settlement keeps only totals; its result is compared with box 46 (Resultado régimen general). */
    private function settlement(?TaxReturn $saved, ?string $box46): array
    {
        if (! $saved) {
            return ['available' => false, 'state' => 'no_settlement', 'box' => '46'];
        }
        $result = BigDecimal::of((string) $saved->result)->toScale(2);
        $declared = $box46 === null ? null : BigDecimal::of($box46)->toScale(2);

        return ['available' => true, 'box' => '46', 'tax_return_id' => $saved->id, 'tax_return_status' => $saved->status,
            'declared' => $declared ? (string) $declared : null, 'erp' => (string) $result,
            'difference' => $declared ? (string) $result->minus($declared) : null,
            'state' => match (true) {
                $declared === null => 'not_declared',
                $declared->isEqualTo($result) => 'matches',
                default => 'differs',
            }];
    }

    private function formula(array $formula, array $declared): array
    {
        $blank = array_values(array_filter(array_map('strval', array_keys($formula['terms'])), fn ($box) => ! isset($declared[$box])));
        if (! isset($declared[$formula['result']]) || array_diff($formula['required'], array_keys($declared)) !== []) {
            return ['rule' => $formula['rule'], 'status' => 'incomplete', 'expected' => null,
                'declared' => $declared[$formula['result']] ?? null, 'blank_as_zero' => []];
        }
        $expected = BigDecimal::zero()->toScale(2);
        foreach ($formula['terms'] as $box => $sign) {
            $value = BigDecimal::of($declared[$box] ?? '0');
            $expected = $sign > 0 ? $expected->plus($value) : $expected->minus($value);
        }

        return ['rule' => $formula['rule'], 'expected' => (string) $expected->toScale(2), 'declared' => $declared[$formula['result']],
            'status' => $expected->isEqualTo(BigDecimal::of($declared[$formula['result']])) ? 'matches' : 'differs',
            'blank_as_zero' => $blank];
    }

    public function receipt(FiledTaxDeclaration $filing): string
    {
        $disk = Storage::disk(config('filesystems.private'));
        if (! $disk->exists($filing->receipt_path)) {
            return 'missing';
        }

        return hash_equals($filing->receipt_sha256, hash('sha256', $disk->get($filing->receipt_path))) ? 'intact' : 'altered';
    }
}
