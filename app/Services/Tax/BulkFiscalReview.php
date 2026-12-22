<?php

namespace App\Services\Tax;

use App\Models\Expense;
use App\Models\IssuedFiscalReview;
use App\Models\PurchaseDocument;
use App\Models\SalesDocument;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Invoices of a quarter still without fiscal review, sorted by what they need. Only ordinary ones can be reviewed
 * together, and each keeps its own review and audit record through the same service as its individual screen.
 */
final class BulkFiscalReview
{
    public const LIMIT = 200;

    public function __construct(private readonly ExpenseFiscalReview $expenses, private readonly PurchaseFiscalReview $purchases,
        private readonly IssuedFiscalReviewService $issued) {}

    /**
     * @param  array  $preview  Model303Projection preview of the quarter.
     * @return list<array{key: string, group: string, class: ?string, href: string, revision: ?string}>
     */
    public function pending(array $preview): array
    {
        $rows = [];
        $received = collect($preview['pendingReceived'] ?? [])->groupBy(fn (array $row) => $row['source_type'].':'.$row['source_id']);
        $expenses = Expense::with(['taxLines', 'fiscalClassification'])->findMany($this->ids($received, 'expense'))->keyBy('id');
        $purchases = PurchaseDocument::with(['lines', 'fiscalClassification'])->findMany($this->ids($received, 'purchase_document'))->keyBy('id');
        foreach ($received as $key => $group) {
            $row = $group[0];
            $rows[] = $this->row($key, $row, $group, $row['source_type'] === 'expense'
                ? $this->expense($expenses[$row['source_id']]) : $this->purchase($purchases[$row['source_id']]));
        }
        $blocking = collect($preview['pendingIssued'] ?? [])->map(fn (array $row) => $row['source_type'].':'.$row['source_id'])->flip();
        $issued = collect($preview['issuedDiagnostics'] ?? [])->reject(fn (array $row) => $row['review_current'])
            ->groupBy(fn (array $row) => $row['source_type'].':'.$row['source_id']);
        $documents = SalesDocument::with(['lines', 'payments'])->findMany($this->ids($issued, 'sales_document'))->keyBy('id');
        foreach ($issued as $key => $group) {
            $document = $documents[$group[0]['source_id']];
            $ordinary = ! $blocking->has($key) && $this->issued->ordinary($document, CarbonImmutable::parse($document->issue_date));
            $rows[] = $this->row($key, $group[0], $group, [
                'group' => $ordinary ? 'ordinary' : 'doubtful', 'class' => $ordinary ? 'domestic_standard' : null, 'blocks' => $blocking->has($key),
                'revision' => $ordinary ? $this->issued->fingerprint($document) : null, 'href' => "/tax/issued/{$document->id}/classification",
                'issues' => $ordinary ? [] : array_values(array_unique($group->flatMap(fn (array $row) => $row['fiscal_issues'])->all())),
            ]);
        }

        return $rows;
    }

    /** @param  list<array{key: string, revision: string}>  $selected */
    public function review(array $preview, array $selected, array $data, Request $request): int
    {
        abort_unless($request->user()->hasRole('admin') && $request->user()->can('manage-tax'), 403);
        $pending = collect($this->pending($preview))->keyBy('key');

        // All or nothing: a partial batch would leave the person guessing which invoices were reviewed.
        DB::transaction(function () use ($selected, $data, $request, $pending) {
            foreach ($selected as $item) {
                $row = $pending->get($item['key']);
                if (! $row || $row['group'] !== 'ordinary' || ! hash_equals((string) $row['revision'], $item['revision'])) {
                    throw ValidationException::withMessages(['documents' => __('The invoice :number has changed or needs its own review. Reload the page.', ['number' => $row['number'] ?? $item['key']])]);
                }
                [$type, $id] = explode(':', $item['key']);
                try {
                    $this->save($type, (int) $id, $row, $data, $request);
                } catch (ValidationException $exception) {
                    throw ValidationException::withMessages(['documents' => $row['number'].': '.collect($exception->errors())->flatten()->first()]);
                }
            }
        });

        return count($selected);
    }

    private function save(string $type, int $id, array $row, array $data, Request $request): void
    {
        $common = ['revision' => $row['revision'], 'confirmed' => true, 'reason' => $data['reason'], 'source_reference' => $row['number']];
        if ($type === 'sales_document') {
            abort_unless(Schema::hasTable((new IssuedFiscalReview)->getTable()), 503);
            $this->issued->save(SalesDocument::findOrFail($id), [...$common, 'accrued_on' => $row['issue_date']], $request->user()->id);

            return;
        }
        $review = [...$common, 'operation_class' => $row['class'], 'registered_on' => $row['date'],
            'deduction_year' => (int) $data['year'], 'deduction_quarter' => (int) $data['quarter']];
        $type === 'expense' ? $this->expenses->save(Expense::findOrFail($id), $review, $request)
            : $this->purchases->save(PurchaseDocument::findOrFail($id), $review, $request);
    }

    private function expense(Expense $expense): array
    {
        $special = in_array($expense->tax_regime, ['intra_community', 'reverse_charge', 'import'], true);
        $href = $special ? "/tax/expenses/{$expense->id}/special-vat" : "/tax/expenses/{$expense->id}/classification";
        if ($expense->currency_code !== 'EUR') {
            return ['group' => 'doubtful', 'class' => null, 'blocks' => true, 'revision' => null, 'href' => "/expenses/{$expense->id}/edit", 'issues' => ['exchange_rate_missing']];
        }
        if ($special) {
            return ['group' => 'special', 'class' => null, 'blocks' => true, 'revision' => null, 'href' => $href, 'issues' => ['regime_'.$expense->tax_regime]];
        }
        $protection = $this->expenses->protectionIssues($expense);
        // Without deductible VAT it only has to be left out of the boxes.
        $class = $this->expenses->reviewIssues($expense, ExpenseFiscalReview::NOT_DEDUCTED) === [] ? ExpenseFiscalReview::NOT_DEDUCTED : 'domestic_current';
        $issues = [...$this->expenses->reviewIssues($expense, $class), ...$protection];

        return ['group' => $issues === [] ? 'ordinary' : 'doubtful', 'class' => $issues === [] ? $class : null, 'blocks' => true,
            'revision' => $this->expenses->revision($expense), 'href' => $href, 'issues' => $issues];
    }

    private function purchase(PurchaseDocument $document): array
    {
        $issues = [...$this->purchases->issues($document), ...$this->purchases->protectionIssues($document)];

        return ['group' => $issues === [] ? 'ordinary' : 'doubtful', 'class' => $issues === [] ? 'domestic_current' : null, 'blocks' => true,
            'revision' => $this->purchases->revision($document), 'href' => "/tax/purchases/{$document->id}/classification", 'issues' => $issues];
    }

    private function row(string $key, array $row, mixed $group, array $review): array
    {
        return ['key' => $key, 'number' => $row['number'], 'date' => $row['date'], 'issue_date' => $row['issue_date'] ?? $row['date'], 'party' => $row['party'],
            'direction' => $row['source_type'] === 'sales_document' ? 'issued' : 'received',
            'base' => round((float) $group->sum('base'), 2), 'vat' => round((float) $group->sum('vat'), 2),
            'deductible' => $row['source_type'] === 'sales_document' ? null : round((float) $group->sum('deductible_vat'), 2), ...$review];
    }

    private function ids(mixed $groups, string $type): array
    {
        return $groups->map(fn ($rows) => $rows[0])->where('source_type', $type)->pluck('source_id')->all();
    }
}
