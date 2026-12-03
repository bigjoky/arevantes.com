<?php

namespace Tests\Feature;

use App\Models\AccountingPeriod;
use App\Models\JournalEntry;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;
use Tests\Support\EconomicFixture;
use Tests\TestCase;

/** Two real processes against a disposable PostgreSQL database ending in _concurrency_test. */
class UnifiedIntakeConcurrencyTest extends TestCase
{
    private function fixture(): array
    {
        if (DB::getDriverName() !== 'pgsql' || ! str_ends_with(DB::connection()->getDatabaseName(), '_concurrency_test')) {
            $this->markTestSkipped('Requires isolated PostgreSQL ending in _concurrency_test.');
        }
        $this->artisan('migrate:fresh', ['--seed' => true, '--force' => true])->assertSuccessful();
        $user = User::factory()->create(['role' => 'admin']);
        $supplier = EconomicFixture::supplier(['legal_name' => 'Proveedor concurrente sintético', 'tax_id' => 'B55667788', 'country' => 'ES', 'is_active' => true]);

        return [$user, $supplier];
    }

    private function race(array $operations): array
    {
        $directory = sys_get_temp_dir().'/arevantes-intake-'.bin2hex(random_bytes(8));
        File::makeDirectory($directory);
        $workers = [];
        try {
            foreach ($operations as $operation) {
                $worker = new Process([PHP_BINARY, base_path('tests/Support/received-invoice-intake-worker.php'), json_encode([...$operation, 'directory' => $directory], JSON_THROW_ON_ERROR)], base_path(), null, null, 60);
                $worker->start();
                $workers[] = $worker;
            }
            $results = [];
            foreach ($workers as $worker) {
                $worker->wait();
                $this->assertTrue($worker->isSuccessful(), $worker->getErrorOutput().$worker->getOutput());
                $results[] = json_decode($worker->getOutput(), true, flags: JSON_THROW_ON_ERROR);
            }

            return $results;
        } finally {
            foreach ($workers as $worker) {
                if ($worker->isRunning()) {
                    $worker->stop();
                }
            }
            File::deleteDirectory($directory);
        }
    }

    public function test_simultaneous_duplicate_registers_once(): void
    {
        [$user, $supplier] = $this->fixture();
        $operation = ['operation' => 'register', 'user' => $user->id, 'supplier' => $supplier->id, 'number' => 'CONC-DUP-1'];
        $results = $this->race([$operation, $operation]);
        $this->assertSame(1, collect($results)->where('status', 'ok')->count());
        $this->assertSame(1, DB::table('expenses')->count());
        $this->assertSame(1, JournalEntry::count());
    }

    public function test_simultaneous_distinct_invoices_both_register_with_distinct_numbers(): void
    {
        [$user, $supplier] = $this->fixture();
        $results = $this->race([
            ['operation' => 'register', 'user' => $user->id, 'supplier' => $supplier->id, 'number' => 'CONC-A'],
            ['operation' => 'register', 'user' => $user->id, 'supplier' => $supplier->id, 'number' => 'CONC-B'],
        ]);
        $this->assertSame(2, collect($results)->where('status', 'ok')->count());
        $this->assertSame(2, DB::table('expenses')->distinct()->count('number'));
        $this->assertSame(2, JournalEntry::distinct()->count('number'));
    }

    public function test_registration_racing_month_closure_never_posts_into_a_closed_month(): void
    {
        [$user, $supplier] = $this->fixture();
        $results = $this->race([
            ['operation' => 'register', 'user' => $user->id, 'supplier' => $supplier->id, 'number' => 'CONC-CLOSE'],
            ['operation' => 'close_month', 'user' => $user->id],
        ]);
        $closed = AccountingPeriod::where('year', 2026)->where('month', 3)->where('status', 'closed')->first();
        if ($closed) {
            $late = JournalEntry::whereYear('entry_date', 2026)->whereMonth('entry_date', 3)->where('created_at', '>', $closed->closed_at)->count();
            $this->assertSame(0, $late);
        }
        $this->assertGreaterThanOrEqual(1, collect($results)->where('status', 'ok')->count());
    }
}
