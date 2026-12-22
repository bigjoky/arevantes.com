<?php

namespace App\Services\Tax;

use App\Models\CompanyProfile;
use App\Models\FiledTaxDeclaration;
use App\Services\Tax\Filing\DeclarationFileBoxes;
use Brick\Math\BigDecimal;

/**
 * Read-only check of a filed 390: against the 303s filed for the same year (latest filing of each period), against
 * what the ERP calculates today and against the formulas of the year's instructions. Never writes, never fills a box,
 * never reports "matches" without both sides, and never treats a missing 303 as zero.
 */
final class Model390Reconciliation
{
    /**
     * 303 boxes summed over the year against the 390 boxes the instructions describe as the same concept (record
     * layouts DR303 and DR390 of each year). Modifications include those of intra-group and insolvency operations,
     * which the 303 does not separate; deductions add the intra-group and intra-EU services lines the 390 separates.
     */
    private const PERIODIC = [
        ['303' => ['14'], '390' => ['29', '649', '31']], ['303' => ['15'], '390' => ['30', '650', '32']],
        ['303' => ['10'], '390' => ['716', '683', '21', '718', '685', '23', '25', '720', '687', '545', '722', '689', '547', '551']],
        ['303' => ['11'], '390' => ['717', '684', '22', '719', '686', '24', '26', '721', '688', '546', '723', '690', '548', '552']],
        ['303' => ['12'], '390' => ['27']], ['303' => ['13'], '390' => ['28']], ['303' => ['27'], '390' => ['47']],
        ['303' => ['28'], '390' => ['48', '512']], ['303' => ['29'], '390' => ['49', '513']],
        ['303' => ['30'], '390' => ['50', '520']], ['303' => ['31'], '390' => ['51', '521']],
        ['303' => ['32'], '390' => ['52']], ['303' => ['33'], '390' => ['53']], ['303' => ['34'], '390' => ['54']], ['303' => ['35'], '390' => ['55']],
        ['303' => ['36'], '390' => ['56', '597']], ['303' => ['37'], '390' => ['57', '598']], ['303' => ['38'], '390' => ['58']], ['303' => ['39'], '390' => ['59']],
        ['303' => ['40'], '390' => ['639', '651']], ['303' => ['41'], '390' => ['62', '652']], ['303' => ['44'], '390' => ['522']],
        ['303' => ['45'], '390' => ['64']], ['303' => ['46'], '390' => ['65']], ['303' => ['77'], '390' => ['659']], ['303' => ['78'], '390' => ['85']],
        ['303' => ['150'], '390' => ['700']], ['303' => ['152'], '390' => ['701']],
    ];

    public function __construct(private readonly FiledDeclarationReconciliation $boxes) {}

    /** The current 390 of the year compared with everything else; null when no 390 is recorded. */
    public function forYear(int $companyId, int $year): ?array
    {
        $filing = FiledDeclarationRegistry::current($companyId, $year, '0A', '390');
        if (! $filing) {
            return null;
        }

        return $this->make($filing, app(Model390Projection::class)->make($year), $this->periodicFilings($companyId, $year));
    }

    /** @param  array<string, ?FiledTaxDeclaration>  $periodic  Latest 303 of each period of the year, null when missing */
    public function make(FiledTaxDeclaration $filing, array $projection, array $periodic): array
    {
        $declared = $filing->boxes;
        $year = (int) $filing->fiscal_year;
        $design = Model390Design::for($year);
        $erp = $projection['boxes'] ?? [];
        $rows = [];
        foreach ($erp as $box => $value) {
            $rows[] = $this->boxes->row((string) $box, $declared[$box] ?? null, $value, true);
        }
        foreach ($declared as $box => $value) {
            if (! array_key_exists($box, $erp)) {
                $rows[] = $this->boxes->row((string) $box, $value, null, false);
            }
        }
        usort($rows, fn ($a, $b) => strnatcmp($a['box'], $b['box']));

        return [
            'filing' => ['id' => $filing->id, 'kind' => $filing->filing_kind, 'receipt_number' => $filing->receipt_number,
                'filed_on' => $filing->filed_on->toDateString(), 'design_version' => $filing->design_version,
                'corrects_filing_id' => $filing->corrects_filing_id],
            'design_current' => $design !== null && $design['version'] === $filing->design_version,
            'provisional' => (bool) ($design['provisional'] ?? true),
            'receipt' => $this->boxes->receipt($filing),
            'file' => app(DeclarationFileBoxes::class)->compare($filing),
            'obligation' => app(Model390Obligation::class)->check(CompanyProfile::find($filing->company_profile_id), $year),
            'boxes' => $rows,
            'periodic_checks' => $this->periodicChecks($declared, $periodic, $year),
            'internal_checks' => $design && $design['formulas'] !== []
                ? array_map(fn ($formula) => $this->formula($formula, $declared), $design['formulas']) : [],
            'internal_checks_status' => $design && $design['formulas'] !== [] ? 'available' : 'instructions_not_published',
            'erp' => ['year_complete' => $projection['year_complete'] ?? false, 'pending' => $projection['pending'] ?? null],
            'ready' => false,
        ];
    }

    /** Latest 303 of every period of the year, in the periodicity its filings use (quarterly unless they are monthly). */
    public function periodicFilings(int $companyId, int $year): array
    {
        $monthly = FiledTaxDeclaration::where(['company_profile_id' => $companyId, 'model' => '303', 'fiscal_year' => $year,
            'periodicity' => 'monthly'])->exists();
        $periods = $monthly ? array_map(fn ($month) => sprintf('%02d', $month), range(1, 12)) : ['1T', '2T', '3T', '4T'];
        $filings = [];
        foreach ($periods as $period) {
            $filings[$period] = FiledDeclarationRegistry::current($companyId, $year, $period);
        }

        return $filings;
    }

    private function periodicChecks(array $declared, array $periodic, int $year): array
    {
        $missing = array_keys(array_filter($periodic, fn ($filing) => $filing === null));
        $pairs = self::PERIODIC;
        // Accrued boxes by rate follow each period's own 303 design (e.g. 2 % and 7.5 % only in 4T 2024).
        $rates = [];
        foreach ($periodic as $period => $filing) {
            foreach (Model303Design::forPeriod($year, (string) $period)['rates'] ?? [] as $group) {
                $rates[(string) (float) $group['rate']] = true;
            }
        }
        foreach (array_keys($rates) as $rate) {
            $boxes390 = Model390Design::rateBoxes('accrued_ordinary', (float) $rate);
            $periodBoxes = fn (string $field) => array_values(array_filter(array_map(
                fn ($period) => collect(Model303Design::forPeriod($year, (string) $period)['rates'] ?? [])
                    ->first(fn ($group) => abs((float) $group['rate'] - (float) $rate) < 0.001)[$field] ?? null, array_keys($periodic))));
            if ($boxes390) {
                $pairs[] = ['303' => array_values(array_unique($periodBoxes('base_box'))), '390' => [$boxes390[0]]];
                $pairs[] = ['303' => array_values(array_unique($periodBoxes('vat_box'))), '390' => [$boxes390[1]]];
            }
        }
        $checks = [];
        foreach ($pairs as $pair) {
            $checks[] = $this->compare('390['.implode('+', $pair['390']).'] = Σ303['.implode('|', $pair['303']).']',
                $this->sum($declared, $pair['390']), $missing === [] ? $this->sumPeriods($periodic, $pair['303']) : null, $missing);
        }
        // Box 95: sum of the amounts to pay of the year's returns, taken from box 69 of the latest filing of each period.
        $payable = null;
        if ($missing === [] && collect($periodic)->every(fn ($filing) => isset($filing->boxes['69']))) {
            $payable = collect($periodic)->reduce(fn ($sum, $filing) => $sum->plus(BigDecimal::max(BigDecimal::zero(),
                BigDecimal::of($filing->boxes['69']))), BigDecimal::zero());
        }
        $checks[] = $this->compare('390[95] = Σ max(0, 303[69])', $this->sum($declared, ['95']), $payable, $missing,
            $missing === [] && $payable === null ? 'box_69_not_declared' : null);
        // Boxes 97-98: the last return's negative result goes to compensation or refund; a positive one leaves both blank.
        $last = end($periodic) ?: null;
        $lastResult = $last && isset($last->boxes['71']) ? BigDecimal::of($last->boxes['71']) : null;
        $checks[] = $this->compare('390[97+98] = |303[71]| of the last period when negative',
            $this->sum($declared, ['97', '98']), $lastResult === null ? null : ($lastResult->isNegative() ? $lastResult->abs() : BigDecimal::zero()),
            $last ? [] : [array_key_last($periodic)], $last && $lastResult === null ? 'box_71_not_declared' : null);

        return $checks;
    }

    private function compare(string $rule, BigDecimal $declared, ?BigDecimal $expected, array $missing, ?string $reason = null): array
    {
        $status = match (true) {
            $missing !== [] => 'incomplete',
            $expected === null => 'incomplete',
            $declared->isEqualTo($expected) => 'matches',
            default => 'differs',
        };

        return ['rule' => $rule, 'status' => $status, 'declared' => (string) $declared->toScale(2),
            'expected' => $expected ? (string) $expected->toScale(2) : null,
            'difference' => $status === 'matches' || $status === 'differs' ? (string) $declared->minus($expected)->toScale(2) : null,
            'missing_periods' => array_values($missing), 'reason' => $reason ?? ($missing !== [] ? 'periodic_returns_missing' : null)];
    }

    /** Boxes left blank on a receipt count as zero once the receipt itself is recorded. */
    private function sum(array $boxes, array $keys): BigDecimal
    {
        return array_reduce($keys, fn ($sum, $box) => $sum->plus(BigDecimal::of($boxes[$box] ?? '0')), BigDecimal::zero());
    }

    private function sumPeriods(array $periodic, array $keys): BigDecimal
    {
        return array_reduce($periodic, fn ($sum, $filing) => $sum->plus($this->sum($filing->boxes, $keys)), BigDecimal::zero());
    }

    private function formula(array $formula, array $declared): array
    {
        $blank = [];
        $expected = BigDecimal::zero();
        foreach ($formula['terms'] as $term) {
            $box = ltrim($term, '-');
            if (! isset($declared[$box])) {
                $blank[] = $box;
            }
            $value = BigDecimal::of($declared[$box] ?? '0');
            $expected = str_starts_with($term, '-') ? $expected->minus($value) : $expected->plus($value);
        }
        $rule = $formula['result'].' = '.str_replace('+ -', '- ', implode(' + ', $formula['terms']));
        if (! isset($declared[$formula['result']])) {
            return ['rule' => $rule, 'status' => 'incomplete', 'expected' => (string) $expected->toScale(2), 'declared' => null, 'blank_as_zero' => $blank];
        }

        return ['rule' => $rule, 'status' => $expected->isEqualTo(BigDecimal::of($declared[$formula['result']])) ? 'matches' : 'differs',
            'expected' => (string) $expected->toScale(2), 'declared' => $declared[$formula['result']], 'blank_as_zero' => $blank];
    }
}
