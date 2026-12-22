<?php

namespace App\Services\Tax\Filing;

use App\Models\CompanyProfile;
use App\Services\Tax\CompanyCensus;
use App\Services\Tax\FiledDeclarationRegistry;
use App\Services\Tax\Model303Preview;
use App\Services\Tax\Model303Projection;
use App\Services\Tax\Model347Design;
use App\Services\Tax\Model347Obligation;
use App\Services\Tax\Model347Projection;
use App\Services\Tax\Model390Design;
use App\Services\Tax\Model390Obligation;
use App\Services\Tax\Model390Projection;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * What the ERP can state for each field of a filing file, with its origin: "erp" (calculated from reviewed
 * documents), "company" (company file), "census" (current reviewed census), "previous_filing" (a filing already
 * recorded) or "derived" (official formula or layout rule). Fields the ERP cannot support are listed as "required" for
 * the person to type, with a reason. Blockers name what prevents a file; nothing is completed to make it pass.
 */
final class DeclarationProposal
{
    public const ORIGINS = ['erp', 'company', 'census', 'previous_filing', 'derived', 'manual'];

    /** Results the 303 layout states as formulas of other boxes; 66 is 64 × 65 % (box 65 "% atribuible"). */
    public const DERIVED_303 = ['27', '45', '46', '64', '66', '87', '69', '71'];

    public function make(string $model, int $year, string $period, string $kind = 'original', ?string $corrected = null): array
    {
        $layout = AeatLayout::for($model, $year);
        if (! $layout) {
            return ['supported' => false, 'fields' => [], 'records' => [], 'required' => [], 'blockers' => ['layout_not_available'],
                'fingerprint' => hash('sha256', 'unsupported')];
        }
        $company = CompanyProfile::first();
        $census = $company ? app(CompanyCensus::class)->check($company, $year) : ['current' => false, 'supported' => false];
        $proposal = match ($model) {
            '303' => $this->model303($layout, $company, $census, $year, $period, $kind, $corrected),
            '390' => $this->model390($layout, $company, $census, $year, $kind, $corrected),
            '347' => $this->model347($company, $year, $kind, $corrected),
        };
        if (! $company || ! Model347Design::spanishTaxId($company->tax_id) || ! filled($company->legal_name)) {
            $proposal['blockers'][] = 'company_identity_incomplete';
        }
        $proposal['blockers'] = array_values(array_unique($proposal['blockers']));
        $proposal += ['supported' => true, 'layout_version' => $layout['version'], 'layout_sha256' => $layout['sha256'], 'records' => []];
        $proposal['fingerprint'] = hash('sha256', json_encode([$proposal['fields'], $proposal['records'], $proposal['blockers']], JSON_THROW_ON_ERROR));

        return $proposal;
    }

    private function model303(array $layout, ?CompanyProfile $company, array $census, int $year, string $period, string $kind, ?string $corrected): array
    {
        $quarter = preg_match('/^([1-4])T$/D', $period, $match) ? (int) $match[1] : null;
        $blockers = [];
        if (! $quarter) {
            // The company files quarterly (user decision); monthly files are not built.
            return ['fields' => [], 'required' => [], 'blockers' => ['period_not_supported']];
        }
        if (! $census['current'] || ! $census['supported']) {
            $blockers[] = 'census_not_supported';
        }
        $last = $quarter === 4;
        $fields = [];
        $set = function (string $page, int $n, ?string $value, string $origin) use (&$fields): void {
            $fields["{$page}#{$n}"] = ['value' => $value, 'origin' => $origin];
        };
        $box = function (string $box, ?string $value, string $origin) use (&$fields, $layout): void {
            if ($key = AeatLayout::boxKey($layout, $box)) {
                $fields[$key] = ['value' => $value, 'origin' => $origin];
            }
        };
        $set('DP30301', 7, $company?->tax_id ? Model347Design::spanishTaxId($company->tax_id) : null, 'company');
        $set('DP30301', 8, $company?->legal_name, 'company');
        $set('DP30301', 9, (string) $year, 'derived');
        $set('DP30301', 10, $period, 'derived');
        // Identification flags for the supported census (general regime, quarterly, common territory, no cash
        // accounting, no prorrata, no REDEME, no SII): notes 3 to 9 of page 1 of the 2026 layout.
        $exonerated390 = $last ? app(Model390Obligation::class)->check($company, $year)['status'] : null;
        if ($last && ! in_array($exonerated390, ['obliged', 'exonerated'], true)) {
            $blockers[] = 'model_390_obligation_unknown';
        }
        foreach ([11 => '2', 12 => '2', 13 => '3', 14 => '2', 15 => '2', 16 => '2', 17 => $last ? '2' : ' ', 18 => $last ? '2' : ' ',
            19 => '2', 22 => '2', 23 => $last ? ($exonerated390 === 'exonerated' ? '1' : '2') : '0', 24 => '0', 25 => '0'] as $n => $value) {
            $set('DP30301', $n, $value, 'census');
        }

        ['books' => $books, 'preview' => $preview] = app(Model303Projection::class)->make($year, $quarter);
        // Same rule as the settlement: books that do not match accounts 472/477 may be missing documents.
        if (($books['accountingCheck']['matches'] ?? false) !== true) {
            $blockers[] = 'books_do_not_match_accounting';
        }
        if (! ($preview['supported'] ?? false)) {
            $blockers[] = 'erp_period_not_supported';
        }
        if (($preview['pendingIssued'] ?? []) !== [] || ($preview['pendingReceived'] ?? []) !== []) {
            $blockers[] = 'documents_pending_review';
        }
        foreach (Model303Preview::boxes($preview) as $code => $value) {
            $box((string) $code, $value === null ? null : (string) BigDecimal::of((string) $value)->toScale(2), 'erp');
        }
        // Zero-rated, exempt and non-subject supplies (boxes 59, 60, 120, 122, 150, 152) are not told apart by the
        // ERP: they must be typed before a file can be confirmed.
        $required = ($preview['zero_rate']['documents'] ?? 0) > 0 ? ['zero_rate_documents'] : [];
        $box('65', '100.00', 'census');

        // Compensation pending from earlier periods: 87 of the previous filed 303 of the year plus a negative result
        // of that period, which outside the last period can only be compensated. 1T depends on the choice made in
        // the previous year's 4T (compensation or refund), so it is typed.
        if ($quarter > 1 && $company) {
            $previous = FiledDeclarationRegistry::current($company->id, $year, ($quarter - 1).'T');
            if ($previous && isset($previous->boxes['71'])) {
                $carry = BigDecimal::of($previous->boxes['87'] ?? '0')->plus(BigDecimal::max(BigDecimal::zero(), BigDecimal::of($previous->boxes['71'])->negated()));
                $box('110', (string) $carry->toScale(2), 'previous_filing');
            } else {
                $blockers[] = 'previous_period_not_recorded';
            }
        } else {
            $required[] = AeatLayout::boxKey($layout, '110');
        }
        $fields = Model303Formulas::apply($layout, $fields);
        $result = BigDecimal::of($fields[AeatLayout::boxKey($layout, '71')]['value'] ?? '0');
        // Type of declaration (note 1 of page 1): I to pay, C to compensate, N for a zero result. Direct debit (U) or
        // refund (D, last period only) are chosen by the person, with the bank account.
        $set('DP30301', 6, match (true) {
            $result->isPositive() => 'I', $result->isNegative() => 'C', default => 'N'
        }, 'derived');
        if ($kind === 'rectifying') {
            $set('DP30303', 31, 'X', 'derived');
            $set('DP30303', 32, $corrected, 'previous_filing');
            array_push($required, AeatLayout::boxKey($layout, '111'), 'DP30303#35');
        }

        return ['fields' => $fields, 'required' => array_values(array_filter($required)), 'blockers' => $blockers];
    }

    private function model390(array $layout, ?CompanyProfile $company, array $census, int $year, string $kind, ?string $corrected): array
    {
        $blockers = [];
        if (! $census['current'] || ! $census['supported']) {
            $blockers[] = 'census_not_supported';
        }
        $obligation = app(Model390Obligation::class)->check($company, $year);
        if ($obligation['status'] !== 'obliged') {
            $blockers[] = 'model_390_not_obliged_or_unknown';
        }
        $projection = app(Model390Projection::class)->make($year);
        if (! ($projection['supported'] ?? false)) {
            $blockers[] = 'erp_period_not_supported';
        }
        if (! ($projection['year_complete'] ?? false)) {
            $blockers[] = 'year_not_finished';
        }
        $pending = $projection['pending'] ?? [];
        if (($pending['issued'] ?? 0) + ($pending['received'] ?? 0) + ($pending['rate_without_box'] ?? 0) > 0 || ($pending['unsupported_quarters'] ?? []) !== []) {
            $blockers[] = 'documents_pending_review';
        }
        // The 390 formulas come only from each year's instructions; those for 2026 are not published (04/12/2026).
        if (Model390Design::for($year)['provisional'] ?? true) {
            $blockers[] = 'instructions_not_published';
        }
        $fields = [];
        $set = function (int $n, ?string $value, string $origin) use (&$fields): void {
            $fields["Pág. 1#{$n}"] = ['value' => $value, 'origin' => $origin];
        };
        $set(7, $company?->tax_id ? Model347Design::spanishTaxId($company->tax_id) : null, 'company');
        $set(8, $company?->legal_name, 'company');
        $set(10, (string) $year, 'derived');
        foreach ([12 => '0', 13 => '0', 15 => '0', 16 => '0', 17 => '2', 19 => '2', 20 => '2', 21 => '2'] as $n => $value) {
            $set($n, $value, 'census');
        }
        $set(23, $kind === 'substitute' ? '1' : '0', 'derived');
        $set(24, $kind === 'substitute_insolvency' ? '1' : '0', 'derived');
        if ($kind !== 'original') {
            $set(25, $corrected, 'previous_filing');
        }
        foreach ($projection['boxes'] ?? [] as $code => $value) {
            if ($value !== null && ($key = AeatLayout::boxKey($layout, (string) $code))) {
                $fields[$key] = ['value' => (string) BigDecimal::of((string) $value)->toScale(2), 'origin' => 'erp'];
            }
        }

        // Statistical data (activity, CNAE code, IAE heading) and the year's results are not kept by the ERP.
        return ['fields' => $fields, 'required' => ['Pág. 1#26', 'Pág. 1#27', 'Pág. 1#28'], 'blockers' => $blockers];
    }

    private function model347(?CompanyProfile $company, int $year, string $kind, ?string $corrected): array
    {
        $blockers = [];
        $projection = app(Model347Projection::class)->make($year);
        $obligation = app(Model347Obligation::class)->check($company, $year, $projection);
        if ($obligation['status'] !== 'obliged') {
            $blockers[] = 'model_347_not_obliged_or_unknown';
        }
        if (! $projection['year_complete']) {
            $blockers[] = 'year_not_finished';
        }
        if ($projection['pending'] !== []) {
            $blockers[] = 'documents_pending_review';
        }
        $records = [];
        foreach ($projection['records'] as $record) {
            if ($record['province_code'] === null) {
                $blockers[] = 'province_unknown';
            }
            unset($record['documents'], $record['issues']);
            $records[] = $record + ['origin' => 'erp'];
        }
        $total = array_reduce($records, fn ($sum, $record) => $sum->plus(BigDecimal::of($record['annual_amount'])), BigDecimal::zero());
        $fields = ['R1#3' => ['value' => (string) $year, 'origin' => 'derived'],
            'R1#4' => ['value' => $company?->tax_id ? Model347Design::spanishTaxId($company->tax_id) : null, 'origin' => 'company'],
            'R1#5' => ['value' => $company?->legal_name, 'origin' => 'company'],
            'R1#7' => ['value' => preg_match('/^\d{9}$/D', $phone = preg_replace('/\D/', '', (string) $company?->phone) ?? '') ? $phone : null, 'origin' => 'company'],
            'R1#10' => ['value' => $kind === 'complementary' ? 'C' : ' ', 'origin' => 'derived'],
            'R1#11' => ['value' => $kind === 'substitute' ? 'S' : ' ', 'origin' => 'derived'],
            'R1#12' => ['value' => $kind === 'original' ? null : $corrected, 'origin' => $kind === 'original' ? 'derived' : 'previous_filing'],
            'R1#13' => ['value' => (string) count($records), 'origin' => 'derived'],
            'R1#14' => ['value' => $total->isNegative() ? 'N' : ' ', 'origin' => 'derived'],
            'R1#15' => ['value' => (string) $total->abs()->toScale(2, RoundingMode::UNNECESSARY), 'origin' => 'derived'],
        ];

        // The contact person and, when the company file has none, the phone are typed.
        return ['fields' => $fields, 'records' => $records, 'required' => ['R1#8', ...($fields['R1#7']['value'] ? [] : ['R1#7'])],
            'blockers' => $blockers];
    }
}
