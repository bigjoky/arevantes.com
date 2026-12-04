<?php

namespace Tests\Feature;

use App\Models\Installation;
use App\Models\TimeEntry;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\Person;
use App\Models\Product;
use App\Models\StockReservation;
use App\Models\TaxRate;
use App\Models\Unit;
use App\Models\Warehouse;
use App\Services\Inventory\StockLedger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class AssignmentTransitionConcurrencyTest extends TestCase
{
    public function test_reassignment_committed_while_transition_waits_is_rechecked_under_lock(): void
    {
        $this->assertReassignmentBlocksTransition('status');
    }

    public function test_reassignment_committed_while_completion_waits_is_rechecked_under_lock(): void
    {
        $this->assertReassignmentBlocksTransition('complete');
    }

    public function test_reassignment_committed_while_checklist_waits_is_rechecked_under_lock(): void
    {
        $this->assertReassignmentBlocksTransition('checklist');
    }

    public function test_reassignment_committed_while_timer_stop_waits_is_rechecked_under_lock(): void
    {
        $this->assertReassignmentBlocksTransition('timer');
    }

    public function test_reassignment_committed_while_arrival_waits_is_rechecked_under_lock(): void
    {
        $this->assertReassignmentBlocksTransition('arrival');
    }

    public function test_reassignment_committed_while_material_consumption_waits_is_rechecked_under_lock(): void
    {
        $this->assertReassignmentBlocksTransition('material');
    }

    public function test_reassignment_committed_while_leave_coverage_waits_denies_entire_batch(): void
    {
        $this->assertReassignmentBlocksTransition('leave');
    }

    public function test_reassignment_committed_while_attachment_waits_creates_no_file_or_row(): void
    {
        $this->assertReassignmentBlocksTransition('attachment');
    }

    public function test_reassignment_committed_while_signature_waits_creates_no_file(): void
    {
        $this->assertReassignmentBlocksTransition('signature');
    }

    private function assertReassignmentBlocksTransition(string $action): void
    {
        if (DB::getDriverName() !== 'pgsql' || config('database.connections.pgsql.host') !== '/tmp/arevantes-auth-pg-socket' || DB::connection()->getDatabaseName() !== 'arevantes_assignment_test') {
            $this->markTestSkipped('Requires marked disposable PostgreSQL.');
        }
        $this->assertSame('arevantes:assignment:synthetic-disposable:v1', DB::selectOne("SELECT shobj_description(oid,'pg_database') AS marker FROM pg_database WHERE datname=current_database()")->marker);
        $this->artisan('migrate:fresh', ['--force' => true])->assertSuccessful();
        $first = User::factory()->create(['role' => $action === 'leave' ? 'commercial' : 'technician']);
        $second = User::factory()->create(['role' => 'technician']);
        $installation = Installation::create(['service_type' => 'solar', 'status' => 'scheduled', 'site_address_line_1' => 'Synthetic']);
        $order = WorkOrder::create(['installation_id' => $installation->id, 'assigned_user_id' => $first->id, 'number' => 'ASSIGNMENT-RACE', 'title' => 'Synthetic', 'kind' => 'maintenance', 'status' => 'planned']);
        $item = $order->checklistItems()->create(['position' => 1, 'label' => 'Synthetic']);
        $entry = $action === 'timer' ? TimeEntry::create(['work_order_id' => $order->id, 'user_id' => $first->id, 'started_at' => now()->subHour(), 'hourly_cost' => 0, 'mileage_rate' => 0]) : null;
        $reservation = null;
        $substitutePerson = null;
        $batchOrder = null;
        if ($action === 'leave') {
            $substitutePerson = Person::create(['category' => 'staff', 'first_name' => 'Synthetic substitute']);
            User::factory()->create(['role' => 'technician', 'person_id' => $substitutePerson->id]);
            $batchOrder = WorkOrder::create(['installation_id' => $installation->id, 'assigned_user_id' => $first->id, 'number' => 'ASSIGNMENT-RACE-BATCH', 'title' => 'Synthetic', 'kind' => 'maintenance', 'status' => 'planned']);
        }
        if ($action === 'material') {
            $warehouse = Warehouse::create(['code' => 'RACE', 'name' => 'Synthetic', 'is_active' => true, 'is_usable' => true]);
            $product = Product::create(['type' => 'product', 'name' => 'Synthetic', 'unit_id' => Unit::firstOrFail()->id, 'tax_rate_id' => TaxRate::firstOrFail()->id, 'sale_price' => 10, 'cost_price' => 5, 'track_stock' => true, 'track_serials' => false, 'is_active' => true]);
            app(StockLedger::class)->post(['type' => 'receipt', 'warehouse_id' => $warehouse->id, 'lines' => [['product_id' => $product->id, 'quantity' => 2, 'unit_cost' => 5]]], $first->id);
            $reservation = StockReservation::create(['installation_id' => $installation->id, 'work_order_id' => $order->id, 'warehouse_id' => $warehouse->id, 'product_id' => $product->id, 'quantity' => 2, 'consumed_quantity' => 0, 'status' => 'active']);
        }
        $directory = sys_get_temp_dir().'/assignment-race-'.str()->uuid();
        $filesBefore = Storage::disk(config('filesystems.private'))->allFiles('work-orders/'.$order->id);
        File::makeDirectory($directory);
        $worker = null;
        try {
            DB::beginTransaction();
            WorkOrder::whereKey($order->id)->update(['assigned_user_id' => $second->id]);
            $worker = new Process([PHP_BINARY, base_path('tests/Support/assignment-transition-worker.php'), json_encode(['directory' => $directory, 'order_id' => $order->id, 'user_id' => $first->id, 'action' => $action, 'item_id' => $item->id, 'entry_id' => $entry?->id, 'reservation_id' => $reservation?->id, 'substitute_person_id' => $substitutePerson?->id, 'batch_order_id' => $batchOrder?->id], JSON_THROW_ON_ERROR)], base_path(), timeout: 30);
            $worker->start();
            $deadline = microtime(true) + 10;
            while (! file_exists($directory.'/ready') && $worker->isRunning() && microtime(true) < $deadline) {
                usleep(10000);
            }
            $this->assertFileExists($directory.'/ready', $worker->getErrorOutput());
            $waiting = false;
            $deadline = microtime(true) + 10;
            while ($worker->isRunning() && microtime(true) < $deadline) {
                $waiting = DB::selectOne("SELECT EXISTS (SELECT 1 FROM pg_stat_activity WHERE application_name = 'arevantes_assignment_race_worker' AND wait_event_type = 'Lock') AS waiting")->waiting;
                if ($waiting) {
                    break;
                }
                usleep(10000);
            }
            $this->assertTrue((bool) $waiting, 'Worker did not block on the order lock.');
            DB::commit();
            $worker->wait();
            $this->assertTrue($worker->isSuccessful(), $worker->getErrorOutput());
            $this->assertSame('403', file_get_contents($directory.'/result'));
            $this->assertSame('planned', $order->fresh()->status);
            $this->assertSame($second->id, $order->fresh()->assigned_user_id);
            $this->assertNull($item->fresh()->completed_at);
            $this->assertSame(0, $order->visits()->count());
            if (in_array($action, ['attachment', 'signature'], true)) {
                $this->assertSame(0, $order->attachments()->count());
                $this->assertEqualsCanonicalizing($filesBefore, Storage::disk(config('filesystems.private'))->allFiles('work-orders/'.$order->id));
                $this->assertNull($order->fresh()->signature_path);
            }
            if ($entry) {
                $this->assertNull($entry->fresh()->ended_at);
            }
            if ($reservation) {
                $this->assertSame('0.000', $reservation->fresh()->consumed_quantity);
                $this->assertDatabaseMissing('stock_movements', ['work_order_id' => $order->id, 'type' => 'issue']);
            }
            if ($action === 'leave') {
                $this->assertDatabaseMissing('work_order_reschedules', ['work_order_id' => $order->id]);
                $this->assertSame($first->id, $batchOrder->fresh()->assigned_user_id);
                $this->assertDatabaseMissing('work_order_reschedules', ['work_order_id' => $batchOrder->id]);
            }
        } finally {
            if (DB::transactionLevel()) {
                DB::rollBack();
            }
            if ($worker?->isRunning()) {
                $worker->stop();
            }
            File::deleteDirectory($directory);
        }
    }
}
