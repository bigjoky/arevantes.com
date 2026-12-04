<?php

use App\Http\Controllers\SalesDocumentController;
use App\Models\Expense;
use App\Models\FiscalObligation;
use App\Models\IssuedFiscalEventCase;
use App\Models\Opportunity;
use App\Models\Quote;
use App\Models\SalesDocument;
use App\Models\TaxDeclarationDraft;
use App\Models\TaxReturn;
use App\Models\User;
use App\Services\Accounting\AccountingSynchronizer;
use App\Services\Documents\DocumentNumber;
use App\Services\Documents\OpportunityNumber;
use App\Services\Tax\Calendar\FiscalObligationLinks;
use App\Services\Tax\Calendar\FiscalObligationRegistry;
use App\Services\Tax\FiledDeclarationRegistry;
use App\Services\Tax\Filing\DeclarationDraftService;
use App\Services\Tax\ImportVat;
use App\Services\Tax\IssuedFiscalEventEvidence;
use App\Services\Tax\IssuedFiscalReviewService;
use App\Services\Tax\SelfAssessedVat;
use App\Services\Tax\VatSettlement;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (DB::connection()->getDriverName() !== 'pgsql' || ! str_ends_with(DB::connection()->getDatabaseName(), '_concurrency_test')) {
    throw new RuntimeException('Concurrency workers require an isolated PostgreSQL test database.');
}
DB::statement("SET statement_timeout = '12s'");
DB::select('SELECT set_config(?, ?, false)', ['application_name', $argv[1]]);
$issue = function () use ($argv) {
    $request = Request::create('/sales/'.$argv[4].'/issue', 'POST', ['issue_date' => '2026-09-15']);
    $request->setUserResolver(fn () => User::findOrFail((int) $argv[3]));
    app(SalesDocumentController::class)->issue($request, SalesDocument::findOrFail((int) $argv[4]), app(AccountingSynchronizer::class));

    return SalesDocument::findOrFail((int) $argv[4])->number;
};
try {
    $result = match ($argv[2]) {
        'draft' => app(VatSettlement::class)->prepare(2026, 3, (int) $argv[3])->id,
        'post' => app(VatSettlement::class)->post(TaxReturn::findOrFail((int) $argv[4]), (int) $argv[3])->journal_entry_id,
        'number' => DB::transaction(fn () => app(DocumentNumber::class)->next('expense', '2026-09-15')['number']),
        'commercial-opportunity' => DB::transaction(function () {
            Carbon::setTestNow('2026-10-26 12:00:00');
            $opportunity = Opportunity::create(['title' => 'Concurrent real opportunity', 'stage' => 'new']);
            $opportunity->update(['code' => app(OpportunityNumber::class)->next($opportunity->id)]);

            return $opportunity->code;
        }),
        'commercial-quote' => DB::transaction(function () {
            $issued = app(DocumentNumber::class)->next('quote', '2026-10-26');
            Quote::create(['number' => $issued['number'], 'document_series_id' => $issued['series']->id, 'status' => 'draft', 'amount' => 0]);

            return $issued['number'];
        }),
        'issue' => $issue(),
        'issued-review' => DB::transaction(function () use ($argv) {
            app(IssuedFiscalReviewService::class)->save(
                SalesDocument::findOrFail((int) $argv[4]),
                json_decode($argv[5], true, flags: JSON_THROW_ON_ERROR),
                (int) $argv[3],
            );

            return SalesDocument::findOrFail((int) $argv[4])->id;
        }),
        'issued-event-evidence' => DB::transaction(function () use ($argv) {
            app(IssuedFiscalEventEvidence::class)->save(
                IssuedFiscalEventCase::findOrFail((int) $argv[4]),
                json_decode($argv[5], true, flags: JSON_THROW_ON_ERROR),
                User::findOrFail((int) $argv[3]),
            );

            return IssuedFiscalEventCase::withCount('versions')->findOrFail((int) $argv[4])->versions_count;
        }),
        'fiscal-obligation' => app(FiscalObligationRegistry::class)->register(
            json_decode($argv[5], true, flags: JSON_THROW_ON_ERROR),
            User::findOrFail((int) $argv[3]),
        )->id,
        'fiscal-obligation-link' => (function () use ($argv) {
            $payload = json_decode($argv[5], true, flags: JSON_THROW_ON_ERROR);

            return app(FiscalObligationLinks::class)->link(FiscalObligation::findOrFail($payload['obligation_id']),
                $payload['type'], $payload['target_id'], 'Synthetic concurrent link', User::findOrFail((int) $argv[3]))->id;
        })(),
        'filed-declaration' => (function () use ($argv) {
            $payload = json_decode($argv[5], true, flags: JSON_THROW_ON_ERROR);
            // Receipts go to a throwaway disk; each worker uses its own receipt number so the race is on the chain.
            config(['filesystems.disks.fiscal-race' => ['driver' => 'local', 'root' => sys_get_temp_dir().'/fiscal-race-filings'],
                'filesystems.private' => 'fiscal-race']);
            $pdf = tempnam(sys_get_temp_dir(), 'race');
            file_put_contents($pdf, "%PDF-1.4\n% synthetic race receipt\n%%EOF\n");
            $payload['receipt_number'] .= '-'.substr($argv[1], -6);

            return app(FiledDeclarationRegistry::class)->record($payload,
                new UploadedFile($pdf, 'justificante.pdf', 'application/pdf', null, true), User::findOrFail((int) $argv[3]))->id;
        })(),
        'declaration-draft' => (function () use ($argv) {
            $payload = json_decode($argv[5], true, flags: JSON_THROW_ON_ERROR);
            Carbon::setTestNow('2026-04-25 10:00:00');
            $service = app(DeclarationDraftService::class);
            $user = User::findOrFail((int) $argv[3]);

            return $payload['action'] === 'confirm'
                ? $service->confirm(TaxDeclarationDraft::findOrFail($payload['draft_id']), $payload['revision'], $user)->id
                : $service->save($payload['data'], $user)->id;
        })(),
        'self-assessed-vat' => (function () use ($argv) {
            $payload = json_decode($argv[5], true, flags: JSON_THROW_ON_ERROR);

            return app(SelfAssessedVat::class)->review(Expense::findOrFail($payload['expense_id']), $payload, User::findOrFail((int) $argv[3]))->id;
        })(),
        'import-vat' => (function () use ($argv) {
            $payload = json_decode($argv[5], true, flags: JSON_THROW_ON_ERROR);
            Carbon::setTestNow('2026-12-03 10:00:00');

            return app(ImportVat::class)->review(Expense::findOrFail($payload['expense_id']), $payload, User::findOrFail((int) $argv[3]))->id;
        })(),
        default => throw new RuntimeException('Unknown operation.'),
    };
    echo json_encode(['status' => 'ok', 'result' => $result], JSON_THROW_ON_ERROR);
} catch (ValidationException $exception) {
    echo json_encode(['status' => 'rejected', 'errors' => array_keys($exception->errors())], JSON_THROW_ON_ERROR);
} catch (HttpException $exception) {
    echo json_encode(['status' => 'rejected', 'http_status' => $exception->getStatusCode()], JSON_THROW_ON_ERROR);
}
