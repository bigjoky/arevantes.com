<?php

namespace App\Services\Tax;

use App\Models\CompanyProfile;
use App\Models\TaxReturn;
use App\Services\Tax\Calendar\FiscalObligationRegistry;
use Carbon\CarbonImmutable;

/**
 * Read-only answer to "how much is this quarter, when is it due and what is missing". Amounts come from the same VAT
 * books as the settlement; the pending work follows the same rules that block the 303 file (DeclarationProposal).
 */
final class FiscalOverview
{
    public function __construct(private readonly VatReport $report, private readonly Model303Projection $projection,
        private readonly VatSettlement $settlement, private readonly VatCarryForward $carry) {}

    /** The quarter being worked on: during the filing month (April, July, October) it is still the previous one. */
    public static function defaultQuarter(int $year): int
    {
        $today = CarbonImmutable::today();
        if ($year !== $today->year) {
            return $year < $today->year ? 4 : 1;
        }

        return $today->month > 1 && $today->month % 3 === 1 ? $today->quarter - 1 : $today->quarter;
    }

    /**
     * The four quarters with their result: the saved one once posted or filed, the current books otherwise.
     *
     * @param  array<int, array<string, mixed>>  $declarations  Rows of FiscalWorkspace::declarationRows for the year.
     */
    public function quarters(int $year, array $declarations): array
    {
        $saved = collect($declarations)->where('model', '303')->keyBy(fn (array $row) => (int) $row['period'][0]);

        return array_map(function (int $quarter) use ($year, $saved) {
            $return = $saved->get($quarter);
            $final = $return && in_array($return['status'], ['prepared', 'filed', 'evidence_pending'], true);
            // The same report and entry the settlement uses, so every screen shows one amount.
            $books = $this->report->make($year, $quarter);
            $entry = $this->settlement->preview($books);

            return ['quarter' => $quarter, 'result' => FiscalWorkspace::decimal($final ? $return['amount'] : $entry['due']),
                'saved' => $final, 'status' => $return['status'] ?? 'not_started',
                'documents' => $books['issued']->concat($books['received'])
                    ->unique(fn (array $row) => $row['source_type'].'-'.$row['source_id'])->count(),
                'carried' => $final ? null : $entry['carry']['applied'],
                'href' => $return['href'] ?? null];
        }, [1, 2, 3, 4]);
    }

    /** Invoices of the quarter still to be reviewed, for the VAT screen. */
    public function documents(int $year, int $quarter): array
    {
        return ['steps' => $this->reviewSteps($this->projection->make($year, $quarter)['preview'])];
    }

    private function reviewSteps(array $preview): array
    {
        return array_map(function (string $key) use ($preview) {
            $count = collect($preview['pending'.ucfirst($key)] ?? [])->unique(fn (array $row) => $row['source_type'].'-'.$row['source_id'])->count();

            return ['code' => $key, 'done' => $count === 0, 'count' => $count];
        }, ['issued', 'received']);
    }

    /** Work left in the quarter before the 303 can be filed. */
    public function pending(?CompanyProfile $company, array $census, int $year, int $quarter): array
    {
        ['books' => $books, 'preview' => $preview] = $this->projection->make($year, $quarter);
        $check = $books['accountingCheck'];
        $steps = [
            ['code' => 'census', 'done' => $census['current'] && $census['supported']],
            ...$this->reviewSteps($preview),
            ['code' => 'accounting', 'done' => $check['matches'] === true,
                'difference' => FiscalWorkspace::decimal(abs($check['outputDifference']) + abs($check['inputDifference']))],
        ];
        if ($quarter > 1) {
            $steps[] = ['code' => 'previous', 'done' => $this->carry->into($year, $quarter)['known']];
        }
        // Rare blockers: listed only while they block.
        if (! $company || ! Model347Design::spanishTaxId($company->tax_id) || ! filled($company->legal_name)) {
            $steps[] = ['code' => 'company', 'done' => false];
        }
        if ($quarter === 4 && ! in_array(app(Model390Obligation::class)->check($company, $year)['status'], ['obliged', 'exonerated'], true)) {
            $steps[] = ['code' => 'model390', 'done' => false];
        }

        return ['supported' => (bool) ($preview['supported'] ?? false), 'steps' => $steps];
    }

    /** The single filing record of the quarter; receipt and entry may still be missing on filings made before they were joined. */
    public function filing(?CompanyProfile $company, int $year, int $quarter): array
    {
        $return = TaxReturn::where(['tax_type' => 'vat', 'year' => $year, 'quarter' => $quarter, 'status' => 'filed'])->first();

        return ['settlement' => $return !== null, 'entry' => $return?->journal_entry_id !== null || ($return && (float) $return->result === 0.0),
            'receipt' => $company !== null && FiledDeclarationRegistry::current($company->id, $year, $quarter.'T') !== null];
    }

    /** Official deadline of the quarterly 303; null while the AEAT calendar of that date is not loaded. */
    public function deadline(array $census, int $year, int $quarter): ?string
    {
        if (! $census['current'] || ($census['settings']['periodicity'] ?? null) !== 'quarterly') {
            return null;
        }

        return FiscalObligationRegistry::filingDeadline('303', $year, $quarter.'T', 'quarterly')?->ends_on->toDateString();
    }

    /** Facts the shown amount does not take into account. */
    public function warnings(int $year, int $quarter): array
    {
        return ['carry' => $this->carry->into($year, $quarter), 'foreignExpenses' => $this->report->foreignExpenses($year, $quarter)->count()];
    }
}
