<?php

namespace App\Services\Tax;

use App\Models\CompanyProfile;
use App\Models\Filed347Record;
use App\Models\FiledTaxDeclaration;
use App\Services\Tax\Filing\DeclarationFileBoxes;
use Brick\Math\BigDecimal;

/**
 * Read-only check of a filed 347: the records in force (the latest original or substitute filing plus the
 * complementary filings made after it) against the ERP's candidates, party by party, and each filing's summary against
 * its own records. Never writes, never fills a record, and never reports "matches" without both sides.
 */
final class Model347Reconciliation
{
    private const AMOUNTS = ['annual_amount', 'q1_amount', 'q2_amount', 'q3_amount', 'q4_amount', 'cash_amount'];

    public function forYear(int $companyId, int $year): ?array
    {
        $filing = FiledDeclarationRegistry::current($companyId, $year, '0A', '347');

        return $filing ? $this->make($filing, app(Model347Projection::class)->make($year)) : null;
    }

    public function make(FiledTaxDeclaration $filing, array $projection): array
    {
        $year = (int) $filing->fiscal_year;
        $chain = $this->chain($filing);
        $declared = [];
        $duplicates = [];
        foreach ($chain as $link) {
            foreach ($link->records as $record) {
                $identity = $this->identity($record->only(['declared_tax_id', 'operation_key', ...Model347Design::FLAGS, 'cash_year']));
                if (isset($declared[$identity])) {
                    $duplicates[] = $identity;
                }
                $declared[$identity] = $record;
            }
        }
        $erp = [];
        foreach ($projection['records'] ?? [] as $record) {
            $erp[$this->identity($record + ['cash_year' => $year])] = $record;
        }
        $reasons = collect([...($projection['excluded'] ?? []), ...($projection['pending'] ?? [])]);
        $below = collect($projection['below_threshold'] ?? [])->keyBy(fn ($party) => $party['declared_tax_id'].'|'.$party['operation_key']);
        $rows = [];
        foreach ($declared as $identity => $record) {
            $rows[] = $this->row($identity, $record, $erp[$identity] ?? null, $year, $below);
        }
        foreach ($erp as $identity => $record) {
            if (! isset($declared[$identity])) {
                $rows[] = ['identity' => $identity, 'declared_tax_id' => $record['declared_tax_id'], 'operation_key' => $record['operation_key'],
                    'status' => 'missing_in_filing', 'declared' => null, 'erp' => $this->amounts($record), 'differences' => [], 'reason' => null];
            }
        }
        usort($rows, fn ($a, $b) => strcmp($a['identity'], $b['identity']));

        return [
            'filing' => ['id' => $filing->id, 'kind' => $filing->filing_kind, 'receipt_number' => $filing->receipt_number,
                'filed_on' => $filing->filed_on->toDateString(), 'design_version' => $filing->design_version],
            'chain' => array_map(fn ($link) => ['id' => $link->id, 'kind' => $link->filing_kind, 'receipt_number' => $link->receipt_number], $chain),
            'provisional' => (bool) (Model347Design::for($year)['provisional'] ?? true),
            'obligation' => app(Model347Obligation::class)->check(CompanyProfile::find($filing->company_profile_id), $year, $projection),
            'records' => $rows,
            'file' => app(DeclarationFileBoxes::class)->compare($filing),
            'duplicates' => $duplicates,
            'summary_checks' => array_merge(...array_map(fn ($link) => $this->summary($link), $chain)),
            'erp' => ['year_complete' => $projection['year_complete'] ?? false, 'excluded' => $reasons->where('reason', '!=', null)
                ->groupBy('reason')->map->count()->all(), 'pending' => count($projection['pending'] ?? []),
                'not_calculated' => $projection['not_calculated'] ?? []],
            'ready' => false,
        ];
    }

    /** The current filing back to the original or substitute it builds on; complementary filings only add records. */
    private function chain(FiledTaxDeclaration $filing): array
    {
        $chain = [$filing];
        while ($filing->filing_kind === 'complementary' && $filing->corrects) {
            $filing = $filing->corrects;
            array_unshift($chain, $filing);
        }

        return $chain;
    }

    private function row(string $identity, Filed347Record $record, ?array $erp, int $year, $below): array
    {
        $declared = $this->amounts($record->only(self::AMOUNTS));
        $base = ['identity' => $identity, 'declared_tax_id' => $record->declared_tax_id, 'operation_key' => $record->operation_key,
            'declared' => $declared, 'erp' => $erp ? $this->amounts($erp) : null, 'differences' => [], 'reason' => null];
        $calculable = in_array($record->operation_key, ['A', 'B'], true) && ! $record->lease_premises && ! $record->cash_basis
            && ! $record->customs_deposit && $record->cash_year === $year && $record->property_transfer_amount === null;
        if (! $calculable) {
            return $base + ['status' => 'erp_not_calculated'];
        }
        if (! $erp) {
            $party = $below->get($record->declared_tax_id.'|'.$record->operation_key);

            return ['status' => 'missing_in_erp', 'reason' => $party ? 'below_threshold_in_erp' : 'not_found_in_erp'] + $base;
        }
        $differences = [];
        foreach (self::AMOUNTS as $field) {
            // A blank on either side is compared as zero only for cash, which the layout leaves blank when not reported.
            $left = $declared[$field] ?? ($field === 'cash_amount' ? '0.00' : null);
            $right = $base['erp'][$field] ?? ($field === 'cash_amount' ? '0.00' : null);
            if ($left === null || $right === null || ! BigDecimal::of($left)->isEqualTo(BigDecimal::of($right))) {
                $differences[$field] = ['declared' => $left, 'erp' => $right];
            }
        }

        return ['status' => $differences === [] ? 'matches' : 'differs', 'differences' => $differences] + $base;
    }

    /** Summary of the declarant record against the records typed with the same filing. */
    private function summary(FiledTaxDeclaration $filing): array
    {
        $boxes = $filing->boxes;
        $total = $filing->records->reduce(fn ($sum, $record) => $sum->plus(BigDecimal::of((string) $record->annual_amount)), BigDecimal::zero());
        $checks = [
            ['filing_id' => $filing->id, 'rule' => 'declared_count = number of records', 'declared' => $boxes['declared_count'] ?? null,
                'expected' => (string) BigDecimal::of($filing->records->count())->toScale(2)],
            ['filing_id' => $filing->id, 'rule' => 'annual_total = Σ annual_amount', 'declared' => $boxes['annual_total'] ?? null,
                'expected' => (string) $total->toScale(2)],
        ];
        foreach ($checks as &$check) {
            $check['status'] = $check['declared'] === null ? 'incomplete'
                : (BigDecimal::of($check['declared'])->isEqualTo(BigDecimal::of($check['expected'])) ? 'matches' : 'differs');
        }
        // Property records are not typed, so their summary cannot be checked.
        $checks[] = ['filing_id' => $filing->id, 'rule' => 'property_count and property_total', 'declared' => $boxes['property_count'] ?? null,
            'expected' => null, 'status' => isset($boxes['property_count']) || isset($boxes['property_total']) ? 'not_checked' : 'not_declared'];

        return $checks;
    }

    private function amounts(array $record): array
    {
        return array_map(fn ($value) => $value === null ? null : (string) BigDecimal::of((string) $value)->toScale(2),
            array_intersect_key($record, array_flip(self::AMOUNTS)));
    }

    private function identity(array $record): string
    {
        return implode('|', [$record['declared_tax_id'], $record['operation_key'],
            ...array_map(fn ($flag) => (int) (bool) ($record[$flag] ?? false), Model347Design::FLAGS), $record['cash_year']]);
    }
}
