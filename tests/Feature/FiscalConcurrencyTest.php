<?php

namespace Tests\Feature;

use App\Models\CompanyCensusVersion;
use App\Models\CompanyProfile;
use App\Models\DocumentSeries;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Filed347Record;
use App\Models\FiledTaxDeclaration;
use App\Models\FiscalObligation;
use App\Models\FiscalObligationEvent;
use App\Models\FiscalObligationLink;
use App\Models\FiscalYear;
use App\Models\ImportVatReview;
use App\Models\IssuedFiscalEventCase;
use App\Models\IssuedFiscalReview;
use App\Models\JournalEntry;
use App\Models\Opportunity;
use App\Models\SalesDocument;
use App\Models\SelfAssessedVatReview;
use App\Models\TaxDeclarationDraft;
use App\Models\TaxReturn;
use App\Models\User;
use App\Services\Accounting\AccountingPeriodManager;
use App\Services\Accounting\AccountingSynchronizer;
use App\Services\Accounting\CustomerPaymentCancellation;
use App\Services\Tax\Calendar\FiscalCalendarLoader;
use App\Services\Tax\Calendar\FiscalObligationLinks;
use App\Services\Tax\Calendar\FiscalObligationRegistry;
use App\Services\Tax\CompanyCensus;
use App\Services\Tax\Filing\DeclarationDraftService;
use App\Services\Tax\ImportVat;
use App\Services\Tax\IssuedFiscalEventEvidence;
use App\Services\Tax\IssuedFiscalReviewService;
use App\Services\Tax\SelfAssessedVat;
use App\Services\Tax\VatSettlement;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use JsonException;
use Symfony\Component\Process\Process;
use Tests\Support\EconomicFixture;
use Tests\TestCase;

class FiscalConcurrencyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'pgsql' || ! str_ends_with(DB::connection()->getDatabaseName(), '_concurrency_test')) {
            $this->markTestSkipped('Requires an isolated PostgreSQL database ending in _concurrency_test.');
        }
        $this->artisan('migrate:fresh', ['--seed' => true, '--force' => true])->assertExitCode(0);
    }

    private function fixture(): User
    {
        $user = User::factory()->create(['role' => 'admin']);
        $expense = EconomicFixture::expense(['expense_category_id' => ExpenseCategory::firstOrFail()->id,
            'created_by' => $user->id, 'number' => 'EXP-CONCURRENT', 'type' => 'invoice',
            'expense_date' => '2026-09-15', 'subtotal' => 100, 'tax_amount' => 21,
            'amount' => 121, 'status' => 'pending']);
        app(AccountingSynchronizer::class)->syncExpense($expense, $user->id);

        return $user;
    }

    /** Start both independent connections while the year lock is held, then release together. */
    private function race(string $operation, int $userId, ?int $returnId = null, ?array $payload = null): array
    {
        $processes = [];
        $names = ['fiscal-race-'.bin2hex(random_bytes(6)), 'fiscal-race-'.bin2hex(random_bytes(6))];
        DB::beginTransaction();
        try {
            if ($operation === 'commercial-opportunity') {
                DB::statement('LOCK TABLE opportunities IN SHARE MODE');
            } elseif ($operation === 'self-assessed-vat') {
                Expense::lockForUpdate()->findOrFail($payload['expense_id']);
            } elseif ($operation === 'import-vat') {
                DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['import-vat:'.$payload['per_worker'][0]['customs_reference']]);
            } elseif (in_array($operation, ['fiscal-obligation', 'filed-declaration', 'declaration-draft'], true)) {
                CompanyProfile::lockForUpdate()->firstOrFail();
            } elseif ($operation === 'fiscal-obligation-link') {
                FiscalObligation::lockForUpdate()->findOrFail($payload['obligation_id']);
            } else {
                FiscalYear::where('year', 2026)->lockForUpdate()->firstOrFail();
            }
            foreach ($names as $index => $name) {
                $command = [PHP_BINARY, base_path('tests/Support/fiscal-concurrency-worker.php'), $name, $operation, (string) $userId, (string) $returnId];
                if ($payload !== null) {
                    // A payload may give each worker its own data (e.g. two expenses competing for one customs declaration).
                    $command[] = json_encode($payload['per_worker'][$index] ?? $payload, JSON_THROW_ON_ERROR);
                }
                $process = new Process($command, base_path(), timeout: 20);
                $process->start();
                $processes[] = $process;
            }
            $deadline = microtime(true) + 8;
            do {
                DB::select('SELECT pg_stat_clear_snapshot()');
                $waiting = DB::table('pg_stat_activity')->whereIn('application_name', $names)->where('wait_event_type', 'Lock')->count();
                if ($waiting === 2) {
                    break;
                }
                usleep(20000);
            } while (microtime(true) < $deadline);
            $this->assertSame(2, $waiting, 'Both independent connections must be blocked before releasing the lock.');
            DB::commit();
            $results = [];
            foreach ($processes as $process) {
                $process->wait();
                $this->assertTrue($process->isSuccessful(), $process->getErrorOutput().$process->getOutput());
                $results[] = $this->workerResult($process);
            }

            return $results;
        } finally {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            foreach ($processes as $process) {
                if ($process->isRunning()) {
                    $process->stop();
                }
            }
        }
    }

    private function issuedDocument(User $user): SalesDocument
    {
        $document = SalesDocument::create(['type' => 'invoice', 'number' => 'ISSUED-CONCURRENT',
            'status' => 'issued', 'issue_date' => '2026-08-15', 'locked_at' => now(),
            'subtotal' => 100, 'tax_amount' => 21, 'amount' => 121,
            'customer_snapshot' => ['country' => 'ES', 'tax_id' => 'B12345678']]);
        $document->lines()->create(['position' => 1, 'description' => 'Synthetic service', 'quantity' => 1,
            'unit_price' => 100, 'subtotal' => 100, 'discount_amount' => 0, 'tax_percent' => 21,
            'tax_amount' => 21, 'total' => 121]);

        return $document->fresh();
    }

    private function startIssuedReview(User $user, SalesDocument $document, array $data, string $name): Process
    {
        $process = new Process([PHP_BINARY, base_path('tests/Support/fiscal-concurrency-worker.php'), $name,
            'issued-review', (string) $user->id, (string) $document->id, json_encode($data, JSON_THROW_ON_ERROR)], base_path(), timeout: 20);
        $process->start();
        $deadline = microtime(true) + 8;
        do {
            DB::select('SELECT pg_stat_clear_snapshot()');
            $waiting = DB::table('pg_stat_activity')->where('application_name', $name)->where('wait_event_type', 'Lock')->exists();
            if ($waiting) {
                return $process;
            }
            usleep(20000);
        } while (microtime(true) < $deadline);

        $process->stop();
        $this->fail('The review worker did not block on the PostgreSQL row lock.');
    }

    private function reviewResult(Process $process): array
    {
        $process->wait();
        $this->assertTrue($process->isSuccessful(), $process->getErrorOutput().$process->getOutput());

        return $this->workerResult($process);
    }

    /** Workers must print exactly one JSON object; show the raw output when they do not. */
    private function workerResult(Process $process): array
    {
        try {
            return json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            $this->fail('Worker output is not a single JSON object ('.$exception->getMessage().").\nSTDOUT:\n"
                .$process->getOutput()."\nSTDERR:\n".$process->getErrorOutput());
        }
    }

    public function test_concurrent_opportunities_consume_the_gap_once_and_initialize_the_normal_counter(): void
    {
        Opportunity::create(['title' => 'Existing', 'stage' => 'new', 'code' => 'OPP-2026-00014']);
        DB::table('commercial_number_reservations')->insert([
            'document_type' => 'opportunity', 'year' => 2026, 'number' => 10,
            'reason' => 'Authorized duplicate removal', 'created_at' => now(),
        ]);

        $results = $this->race('commercial-opportunity', 0);
        $numbers = array_column($results, 'result');
        sort($numbers);
        $this->assertSame(['OPP-2026-00010', 'OPP-2026-00015'], $numbers);
        $this->assertSame(16, (int) DB::table('opportunity_number_sequences')->where('year', 2026)->value('next_number'));
        $this->assertDatabaseMissing('commercial_number_reservations', ['document_type' => 'opportunity', 'consumed_at' => null]);
    }

    public function test_concurrent_quotes_consume_the_gap_once_without_skipping_eight(): void
    {
        $series = DocumentSeries::where('document_type', 'quote')->where('fiscal_year_id', FiscalYear::where('year', 2026)->firstOrFail()->id)->firstOrFail();
        $series->update(['next_number' => 8]);
        DB::table('commercial_number_reservations')->insert([
            'document_type' => 'quote', 'year' => 2026, 'number' => 6,
            'reason' => 'Authorized duplicate removal', 'created_at' => now(),
        ]);

        $results = $this->race('commercial-quote', 0);
        $numbers = array_column($results, 'result');
        sort($numbers);
        $this->assertSame(['PRE-2026-00006', 'PRE-2026-00008'], $numbers);
        $this->assertSame(9, (int) $series->fresh()->next_number);
        $this->assertDatabaseMissing('commercial_number_reservations', ['document_type' => 'quote', 'consumed_at' => null]);
    }

    public function test_concurrent_draft_creation_keeps_one_period_and_no_settlement_entries(): void
    {
        $user = $this->fixture();
        $entries = JournalEntry::count();
        $results = $this->race('draft', $user->id);
        $this->assertSame(1, count(array_filter($results, fn ($result) => $result['status'] === 'ok')));
        $this->assertSame(1, count(array_filter($results, fn ($result) => $result['status'] === 'rejected')));
        $this->assertDatabaseCount('tax_returns', 1);
        $this->assertSame($entries, JournalEntry::count());
    }

    public function test_concurrent_posting_keeps_one_balanced_entry(): void
    {
        $user = $this->fixture();
        $return = app(VatSettlement::class)->prepare(2026, 3, $user->id);
        app(VatSettlement::class)->review($return, $user->id, 'Reviewed');
        $entries = JournalEntry::count();
        $results = $this->race('post', $user->id, $return->id);
        $this->assertSame(1, count(array_filter($results, fn ($result) => $result['status'] === 'ok')));
        $this->assertSame(1, count(array_filter($results, fn ($result) => $result['status'] === 'rejected')));
        $this->assertSame($entries + 1, JournalEntry::count());
        $entry = $return->fresh()->journalEntry;
        $this->assertEquals($entry->lines->sum('debit'), $entry->lines->sum('credit'));
        $this->assertSame('prepared', $return->fresh()->status);
    }

    public function test_concurrent_numbers_are_unique_and_advance_series_twice(): void
    {
        $user = $this->fixture();
        $series = DocumentSeries::where('document_type', 'expense')->where('fiscal_year_id', FiscalYear::where('year', 2026)->firstOrFail()->id)->firstOrFail();
        $next = $series->next_number;
        $results = $this->race('number', $user->id);
        $this->assertSame(['ok', 'ok'], array_column($results, 'status'));
        $this->assertCount(2, array_unique(array_column($results, 'result')));
        $this->assertSame($next + 2, $series->fresh()->next_number);
    }

    public function test_concurrent_fiscal_obligation_registration_creates_one_obligation_and_one_audit_event(): void
    {
        app(FiscalCalendarLoader::class)->load(2026);
        $user = User::factory()->create(['role' => 'admin']);
        $results = $this->race('fiscal-obligation', $user->id, payload: ['model' => '303', 'fiscal_year' => 2026,
            'period' => '1T', 'periodicity' => 'quarterly', 'reason' => 'Synthetic concurrent registration']);

        $this->assertEqualsCanonicalizing(['ok', 'rejected'], array_column($results, 'status'));
        $this->assertSame(['period'], collect($results)->firstWhere('status', 'rejected')['errors']);
        $obligation = FiscalObligation::sole();
        $this->assertSame(['pending_census', '2026-04-20'], [$obligation->applicability, $obligation->filingDeadline->ends_on->toDateString()]);
        $this->assertSame(1, FiscalObligationEvent::where('fiscal_obligation_id', $obligation->id)->count());
    }

    public function test_concurrent_declaration_links_keep_one_active_link_and_one_audit_event(): void
    {
        app(FiscalCalendarLoader::class)->load(2026);
        $user = User::factory()->create(['role' => 'admin']);
        $obligation = app(FiscalObligationRegistry::class)->register(['model' => '303', 'fiscal_year' => 2026, 'period' => '3T',
            'periodicity' => 'quarterly', 'reason' => 'Synthetic obligation'], $user);
        $return = TaxReturn::create(['tax_type' => 'vat', 'year' => 2026, 'quarter' => 3, 'period_from' => '2026-07-01',
            'period_to' => '2026-09-30', 'status' => 'prepared', 'output_vat' => 0, 'input_vat' => 0, 'result' => 0,
            'result_option' => 'none', 'snapshot' => [], 'prepared_at' => now()]);
        $results = $this->race('fiscal-obligation-link', $user->id, payload: ['obligation_id' => $obligation->id,
            'type' => FiscalObligationLinks::TAX_RETURN, 'target_id' => $return->id]);

        $this->assertEqualsCanonicalizing(['ok', 'rejected'], array_column($results, 'status'));
        $this->assertSame(['target'], collect($results)->firstWhere('status', 'rejected')['errors']);
        $this->assertSame(1, FiscalObligationLink::where(['tax_return_id' => $return->id, 'status' => 'active'])->count());
        $this->assertSame(1, FiscalObligationEvent::where(['fiscal_obligation_id' => $obligation->id, 'event' => 'linked'])->count());
        $this->assertSame('prepared', $return->fresh()->status);
    }

    public function test_concurrent_invoice_issue_uses_one_number_and_one_accounting_entry(): void
    {
        $user = $this->fixture();
        $invoice = SalesDocument::create(['type' => 'invoice', 'number' => 'DRAFT-CONCURRENT',
            'status' => 'draft', 'issue_date' => '2026-09-15', 'subtotal' => 100,
            'tax_amount' => 21, 'amount' => 121, 'customer_snapshot' => ['company_name' => 'Test customer']]);
        $series = DocumentSeries::where('document_type', 'invoice')->where('fiscal_year_id', FiscalYear::where('year', 2026)->firstOrFail()->id)->firstOrFail();
        $next = $series->next_number;
        $entries = JournalEntry::count();
        $results = $this->race('issue', $user->id, $invoice->id);
        $this->assertSame(1, count(array_filter($results, fn ($result) => $result['status'] === 'ok')));
        $this->assertSame(1, count(array_filter($results, fn ($result) => $result['status'] === 'rejected')));
        $this->assertSame('issued', $invoice->fresh()->status);
        $this->assertNotNull($invoice->fresh()->locked_at);
        $this->assertSame($next + 1, $series->fresh()->next_number);
        $this->assertSame($entries + 1, JournalEntry::count());
    }

    public function test_issued_review_waits_for_month_close_and_then_respects_protected_period(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $document = $this->issuedDocument($user);
        $data = ['revision' => app(IssuedFiscalReviewService::class)->fingerprint($document), 'accrued_on' => '2026-08-15',
            'source_reference' => 'Synthetic contract', 'reason' => 'Concurrency test evidence'];
        $name = 'issued-review-close-'.bin2hex(random_bytes(6));
        DB::beginTransaction();
        $process = null;
        try {
            FiscalYear::where('year', 2026)->lockForUpdate()->firstOrFail();
            $process = $this->startIssuedReview($user, $document, $data, $name);
            app(AccountingPeriodManager::class)->close(2026, 7, $user->id,
                ['documents' => true, 'bank' => true, 'tax' => true], 'Synthetic concurrency close');
            DB::commit();
            $result = $this->reviewResult($process);
        } finally {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            if ($process?->isRunning()) {
                $process->stop();
            }
        }
        $this->assertSame('rejected', $result['status']);
        $this->assertSame('closed', DB::table('accounting_periods')->where(['year' => 2026, 'month' => 7])->value('status'));
        $this->assertSame(0, IssuedFiscalReview::count());
        $this->assertSame('issued', $document->fresh()->status);
    }

    public function test_issued_review_serializes_with_real_vat_preparation_and_posting_then_respects_protected_return(): void
    {
        $user = $this->fixture();
        $document = $this->issuedDocument($user);
        app(AccountingSynchronizer::class)->syncSalesDocument($document, $user->id);
        $return = app(VatSettlement::class)->prepare(2026, 3, $user->id);
        app(VatSettlement::class)->review($return, $user->id, 'Concurrent settlement fixture');
        $data = ['revision' => app(IssuedFiscalReviewService::class)->fingerprint($document->fresh()), 'accrued_on' => '2026-08-15',
            'source_reference' => 'Synthetic contract', 'reason' => 'Concurrency test evidence'];
        $name = 'issued-review-vat-'.bin2hex(random_bytes(6));
        DB::beginTransaction();
        $process = null;
        try {
            FiscalYear::where('year', 2026)->lockForUpdate()->firstOrFail();
            $process = $this->startIssuedReview($user, $document, $data, $name);
            app(VatSettlement::class)->post($return, $user->id);
            $snapshot = $return->fresh()->snapshot;
            DB::commit();
            $result = $this->reviewResult($process);
        } finally {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            if ($process?->isRunning()) {
                $process->stop();
            }
        }
        $this->assertSame('rejected', $result['status']);
        $this->assertSame($snapshot, $return->fresh()->snapshot);
        $this->assertSame('prepared', $return->fresh()->status);
        $this->assertNotNull($return->fresh()->journal_entry_id);
        $this->assertSame('issued', $document->fresh()->status);
        $this->assertSame(0, IssuedFiscalReview::count());
    }

    public function test_payment_void_serializes_with_review_and_rejects_the_obsolete_revision(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $document = $this->issuedDocument($user);
        $payment = $document->payments()->create(['paid_at' => '2026-08-20', 'amount' => 10, 'method' => 'cash', 'created_by' => $user->id]);
        $data = ['revision' => app(IssuedFiscalReviewService::class)->fingerprint($document->fresh()), 'accrued_on' => '2026-08-15',
            'source_reference' => 'Synthetic contract', 'reason' => 'Concurrency test evidence'];
        $name = 'issued-review-payment-'.bin2hex(random_bytes(6));
        DB::beginTransaction();
        $process = null;
        try {
            SalesDocument::whereKey($document->id)->lockForUpdate()->firstOrFail();
            $process = $this->startIssuedReview($user, $document, $data, $name);
            app(CustomerPaymentCancellation::class)->cancel($document, $payment->id, $user,
                'Concurrent receipt cancellation', (string) Str::uuid(), $payment->cancellationRevision());
            DB::commit();
            $result = $this->reviewResult($process);
        } finally {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            if ($process?->isRunning()) {
                $process->stop();
            }
        }
        $this->assertSame('rejected', $result['status']);
        $this->assertNotNull($payment->fresh()->voided_at);
        $this->assertSame(0, IssuedFiscalReview::count());
        $this->assertSame('issued', $document->fresh()->status);
    }

    public function test_concurrent_event_evidence_versions_are_serialized_and_have_no_financial_effects(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $document = $this->issuedDocument($user);
        $payment = $document->payments()->create(['paid_at' => '2026-08-20', 'amount' => 10, 'method' => 'cash', 'created_by' => $user->id]);
        $data = ['event_type' => 'advance', 'evidence_date' => '2026-08-20', 'source_reference' => 'Synthetic receipt',
            'reason' => 'Concurrency fixture version', 'evidence_confirmed' => true,
            'source_references' => [['kind' => 'receipt', 'reference' => 'R-1', 'description' => 'Synthetic evidence']],
            'details' => ['operation_description' => 'Synthetic milestone', 'allocations' => [[
                'line_id' => $document->lines()->firstOrFail()->id, 'reference' => 'M1', 'amount' => '10.00', 'currency' => 'EUR', 'tax_rate' => '21.00',
            ]]],
            'links' => [['role' => 'operation_document', 'id' => $document->id], ['role' => 'payment', 'id' => $payment->id],
                ['role' => 'allocation_line', 'id' => $document->lines()->firstOrFail()->id]]];
        $caseVersion = app(IssuedFiscalEventEvidence::class)->save(null, $data, $user);
        $case = IssuedFiscalEventCase::findOrFail($caseVersion->case_id);
        $entriesBefore = JournalEntry::count();
        $returnCountBefore = TaxReturn::count();
        $documentBefore = $document->fresh()->getAttributes();
        $paymentBefore = $payment->fresh()->getAttributes();

        $results = $this->race('issued-event-evidence', $user->id, $case->id, $data);

        $this->assertSame(['ok', 'ok'], array_column($results, 'status'));
        $versions = IssuedFiscalEventCase::with('versions')->findOrFail($case->id)->versions->pluck('version')->sort()->values()->all();
        $this->assertSame([1, 2, 3], $versions);
        $this->assertSame($entriesBefore, JournalEntry::count());
        $this->assertSame($returnCountBefore, TaxReturn::count());
        $this->assertSame($documentBefore, $document->fresh()->getAttributes());
        $this->assertSame($paymentBefore, $payment->fresh()->getAttributes());
    }

    public function test_concurrent_filed_originals_record_one_original_per_period(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $results = $this->race('filed-declaration', $user->id, payload: $this->filedPayload());

        $this->assertEqualsCanonicalizing(['ok', 'rejected'], array_column($results, 'status'));
        $this->assertSame(['filing_kind'], collect($results)->firstWhere('status', 'rejected')['errors']);
        $this->assertSame(1, FiledTaxDeclaration::where(['fiscal_year' => 2025, 'period' => '2T'])->count());
    }

    public function test_concurrent_filed_390_originals_record_one_per_year(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $results = $this->race('filed-declaration', $user->id, payload: $this->filedPayload(['model' => '390', 'period' => '0A',
            'receipt_number' => '390RACE', 'filed_on' => '2026-01-28', 'boxes' => ['05' => '1000.00']]));

        $this->assertEqualsCanonicalizing(['ok', 'rejected'], array_column($results, 'status'));
        $this->assertSame(['filing_kind'], collect($results)->firstWhere('status', 'rejected')['errors']);
        $this->assertSame(1, FiledTaxDeclaration::where(['model' => '390', 'fiscal_year' => 2025, 'period' => '0A'])->count());
    }

    public function test_concurrent_filed_347_complementaries_keep_one_chain_with_its_records(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $party = ['declared_tax_id' => 'B12345674', 'name' => 'CLIENTE CARRERA SL', 'province_code' => '28', 'operation_key' => 'B',
            'annual_amount' => '4000.00', 'q1_amount' => '4000.00', 'q2_amount' => '0', 'q3_amount' => '0', 'q4_amount' => '0'];
        $base = ['model' => '347', 'period' => '0A', 'filed_on' => '2026-02-20', 'boxes' => ['declared_count' => '1', 'annual_total' => '4000.00'],
            'records' => [$party]];
        $this->race('filed-declaration', $user->id, payload: $this->filedPayload([...$base, 'receipt_number' => '347RACE']));
        $original = FiledTaxDeclaration::where('model', '347')->sole();
        $results = $this->race('filed-declaration', $user->id, payload: $this->filedPayload([...$base, 'filing_kind' => 'complementary',
            'receipt_number' => '347RACEC', 'filed_on' => '2026-03-02', 'corrected_receipt_number' => $original->receipt_number,
            'records' => [[...$party, 'declared_tax_id' => 'A58818501']]]));

        $this->assertEqualsCanonicalizing(['ok', 'rejected'], array_column($results, 'status'));
        $this->assertSame(['corrected_receipt_number'], collect($results)->firstWhere('status', 'rejected')['errors']);
        $this->assertSame(1, FiledTaxDeclaration::where('corrects_filing_id', $original->id)->count());
        // The rejected filing left no orphan records behind.
        $this->assertSame(2, Filed347Record::count());
    }

    public function test_concurrent_corrections_of_the_same_filing_keep_the_chain_linear(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $this->race('filed-declaration', $user->id, payload: $this->filedPayload());
        $original = FiledTaxDeclaration::sole();
        $results = $this->race('filed-declaration', $user->id, payload: $this->filedPayload([
            'filing_kind' => 'rectifying', 'filed_on' => '2025-10-02', 'corrected_receipt_number' => $original->receipt_number]));

        $this->assertEqualsCanonicalizing(['ok', 'rejected'], array_column($results, 'status'));
        $this->assertSame(['corrected_receipt_number'], collect($results)->firstWhere('status', 'rejected')['errors']);
        $this->assertSame(1, FiledTaxDeclaration::where('corrects_filing_id', $original->id)->count());
    }

    public function test_concurrent_draft_saves_and_confirmations_from_one_revision_keep_one_version_each(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $this->travelTo(now()->setDate(2026, 4, 25));
        $company = CompanyProfile::firstOrFail();
        $company->update(['tax_id' => 'B12345674', 'legal_name' => 'Arevantes Instalaciones, S.L.', 'phone' => '600 123 456']);
        CompanyCensusVersion::create(['company_profile_id' => $company->id, 'year' => 2026, 'status' => 'reviewed',
            'settings' => ['model303' => 'yes', 'vat_regime' => 'general', 'periodicity' => 'quarterly', 'territory' => 'common',
                'cash_accounting' => 'no', 'cash_recipient' => 'no', 'prorrata' => 'none', 'redeme' => 'no', 'sii' => 'no'],
            'company_snapshot' => app(CompanyCensus::class)->identity($company->fresh()), 'company_fingerprint' => app(CompanyCensus::class)->fingerprint($company->fresh()),
            'author_name' => 'Synthetic reviewer', 'source_reference' => 'Synthetic census', 'reason' => 'Synthetic census for tests']);
        $data = ['model' => '303', 'fiscal_year' => 2026, 'period' => '1T', 'filing_kind' => 'original', 'revision' => 'new',
            'reason' => 'Synthetic concurrent 303 draft', 'fields' => ['DP30303#20' => ['value' => '0', 'reason' => 'No compensation carried from 4T 2025']]];

        $saved = $this->race('declaration-draft', $user->id, payload: ['action' => 'save', 'data' => $data]);
        $this->assertEqualsCanonicalizing(['ok', 'rejected'], array_column($saved, 'status'));
        $this->assertContains(['revision'], array_column($saved, 'errors'));
        $draft = TaxDeclarationDraft::sole();

        $confirmed = $this->race('declaration-draft', $user->id, payload: ['action' => 'confirm', 'draft_id' => $draft->id, 'revision' => (string) $draft->id]);
        $this->assertEqualsCanonicalizing(['ok', 'rejected'], array_column($confirmed, 'status'), json_encode($confirmed));
        $this->assertContains(['revision'], array_column($confirmed, 'errors'));
        $this->assertSame([1, 2], [TaxDeclarationDraft::where('status', 'confirmed')->count(), TaxDeclarationDraft::max('version')]);
    }

    public function test_concurrent_filings_from_one_exported_file_record_one_filing_linked_to_it(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $this->travelTo(now()->setDate(2026, 4, 25));
        // Files go to a throwaway disk, never to the application's private storage.
        config(['filesystems.disks.fiscal-race' => ['driver' => 'local', 'root' => sys_get_temp_dir().'/fiscal-race-filings'],
            'filesystems.private' => 'fiscal-race']);
        $company = CompanyProfile::firstOrFail();
        $company->update(['tax_id' => 'B12345674', 'legal_name' => 'Arevantes Instalaciones, S.L.', 'phone' => '600 123 456']);
        CompanyCensusVersion::create(['company_profile_id' => $company->id, 'year' => 2026, 'status' => 'reviewed',
            'settings' => ['model303' => 'yes', 'vat_regime' => 'general', 'periodicity' => 'quarterly', 'territory' => 'common',
                'cash_accounting' => 'no', 'cash_recipient' => 'no', 'prorrata' => 'none', 'redeme' => 'no', 'sii' => 'no'],
            'company_snapshot' => app(CompanyCensus::class)->identity($company->fresh()), 'company_fingerprint' => app(CompanyCensus::class)->fingerprint($company->fresh()),
            'author_name' => 'Synthetic reviewer', 'source_reference' => 'Synthetic census', 'reason' => 'Synthetic census for tests']);
        $service = app(DeclarationDraftService::class);
        $draft = $service->save(['model' => '303', 'fiscal_year' => 2026, 'period' => '1T', 'filing_kind' => 'original', 'revision' => 'new',
            'reason' => 'Synthetic concurrent 303 draft', 'fields' => ['DP30303#20' => ['value' => '0', 'reason' => 'No compensation carried from 4T 2025']]], $user);
        $export = $service->export($service->confirm($draft, (string) $draft->id, $user), $user);

        $results = $this->race('filed-declaration', $user->id, payload: $this->filedPayload(['fiscal_year' => 2026, 'period' => '1T',
            'receipt_number' => '303FILE', 'filed_on' => '2026-04-20', 'boxes' => ['71' => '0.00'],
            'tax_declaration_export_id' => $export->id, 'matches_export' => true]));
        $this->assertEqualsCanonicalizing(['ok', 'rejected'], array_column($results, 'status'), json_encode($results));
        $this->assertContains(['tax_declaration_export_id'], array_column($results, 'errors'));
        $this->assertSame($export->id, FiledTaxDeclaration::where('model', '303')->where('fiscal_year', 2026)->sole()->tax_declaration_export_id);
    }

    private function filedPayload(array $overrides = []): array
    {
        return $overrides + ['model' => '303', 'fiscal_year' => 2025, 'period' => '2T', 'filing_kind' => 'original',
            'receipt_number' => '303RACE', 'csv' => 'SYNTHETICRACE', 'filed_on' => '2025-07-18',
            'boxes' => ['09' => '210.00'], 'reason' => 'Synthetic concurrent filing'];
    }

    public function test_concurrent_self_assessed_reviews_from_the_same_revision_record_one_review(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $expense = EconomicFixture::expense(['expense_category_id' => ExpenseCategory::firstOrFail()->id, 'created_by' => $user->id,
            'number' => 'EXP-SELF-RACE', 'type' => 'invoice', 'document_number' => 'EU-RACE', 'issuer_legal_name' => 'Lieferant GmbH',
            'issuer_tax_id' => 'DE123456789', 'issuer_country' => 'DE', 'expense_date' => '2026-08-10', 'currency_code' => 'EUR',
            'tax_regime' => 'intra_community', 'subtotal' => 1000, 'tax_amount' => 0, 'amount' => 1000, 'status' => 'pending']);
        $results = $this->race('self-assessed-vat', $user->id, payload: ['expense_id' => $expense->id,
            'revision' => app(SelfAssessedVat::class)->revision($expense), 'operation_kind' => 'intra_eu_goods', 'investment' => false,
            'supplier_vat_number' => 'DE123456789', 'invoice_mention_confirmed' => true, 'tax_rate' => '21', 'deductible_vat' => '210.00',
            'accrual_year' => 2026, 'accrual_quarter' => 3, 'deduction_year' => 2026, 'deduction_quarter' => 3,
            'source_reference' => 'Synthetic race', 'reason' => 'Synthetic concurrent review']);

        $this->assertEqualsCanonicalizing(['ok', 'rejected'], array_column($results, 'status'));
        $this->assertSame(['revision'], collect($results)->firstWhere('status', 'rejected')['errors']);
        $this->assertSame(1, SelfAssessedVatReview::where('expense_id', $expense->id)->count());
    }

    public function test_concurrent_import_reviews_of_one_customs_declaration_on_two_expenses_record_one(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $payloads = [];
        foreach (['CN-RACE-1', 'CN-RACE-2'] as $number) {
            $expense = EconomicFixture::expense(['expense_category_id' => ExpenseCategory::firstOrFail()->id, 'created_by' => $user->id,
                'number' => 'EXP-'.$number, 'type' => 'invoice', 'document_number' => $number, 'issuer_legal_name' => 'Shenzhen Supplier Ltd',
                'issuer_tax_id' => 'CN91440300MA5', 'issuer_country' => 'CN', 'expense_date' => '2026-08-10', 'currency_code' => 'USD',
                'tax_regime' => 'import', 'subtotal' => 1100, 'tax_amount' => 0, 'amount' => 1100, 'status' => 'pending']);
            $payloads[] = ['expense_id' => $expense->id, 'revision' => app(ImportVat::class)->revision($expense),
                'customs_reference' => '26ES00281112345678', 'customs_date' => '2026-08-20', 'investment' => false,
                'taxable_base' => '1050.40', 'import_vat' => '220.58', 'deductible_vat' => '220.58', 'deduction_year' => 2026,
                'deduction_quarter' => 3, 'customs_document_confirmed' => true, 'source_reference' => 'Synthetic DUA',
                'reason' => 'Synthetic concurrent import review'];
        }
        $results = $this->race('import-vat', $user->id, payload: ['per_worker' => $payloads]);

        $this->assertEqualsCanonicalizing(['ok', 'rejected'], array_column($results, 'status'));
        $this->assertSame(['customs_reference'], collect($results)->firstWhere('status', 'rejected')['errors']);
        $this->assertSame(1, ImportVatReview::where('customs_reference', '26ES00281112345678')->count());
    }
}
