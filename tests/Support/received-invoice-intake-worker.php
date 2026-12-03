<?php

use App\Models\ExpenseCategory;
use App\Services\Accounting\AccountingPeriodManager;
use App\Services\Finance\ReceivedInvoiceIntake;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (DB::getDriverName() !== 'pgsql' || ! str_ends_with(DB::connection()->getDatabaseName(), '_concurrency_test')) {
    throw new RuntimeException('Disposable *_concurrency_test PostgreSQL database required.');
}
$data = json_decode($argv[1], true, flags: JSON_THROW_ON_ERROR);
DB::statement("SET statement_timeout = '20s'");
file_put_contents($data['directory'].'/'.getmypid().'.ready', 'ready');
$deadline = microtime(true) + 8;
while (count(glob($data['directory'].'/*.ready')) < 2) {
    if (microtime(true) > $deadline) {
        throw new RuntimeException('Concurrency barrier timed out.');
    }
    usleep(10000);
}
try {
    $result = match ($data['operation']) {
        'register' => app(ReceivedInvoiceIntake::class)->registerExpense([
            'expense_category_id' => ExpenseCategory::firstOrFail()->id, 'supplier_id' => $data['supplier'], 'type' => 'invoice',
            'document_number' => $data['number'], 'issuer_legal_name' => 'Proveedor concurrente sintético', 'issuer_tax_id' => 'B55667788',
            'issuer_country' => 'ES', 'expense_date' => '2026-03-10', 'accounting_date' => $data['accounting_date'] ?? '2026-03-12',
            'currency_code' => 'EUR', 'tax_regime' => 'standard', 'deductible_expense_percent' => 100,
            'subtotal' => 100, 'tax_amount' => 21, 'withholding_rate' => 0, 'withholding_amount' => 0,
        ], [['position' => 1, 'kind' => 'vat', 'taxable_base' => 100, 'tax_rate' => 21, 'tax_amount' => 21, 'deductible_percent' => 100, 'deductible_amount' => 21]],
            [], $data['user'], 'form', true)->id,
        'close_month' => app(AccountingPeriodManager::class)->close(2026, 3, $data['user'], ['reviewed' => true], null)->id,
        default => throw new RuntimeException('Unknown operation.'),
    };
    echo json_encode(['status' => 'ok', 'result' => $result], JSON_THROW_ON_ERROR);
} catch (ValidationException|HttpException $exception) {
    echo json_encode(['status' => 'rejected'], JSON_THROW_ON_ERROR);
}
