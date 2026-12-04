<?php

namespace Tests\Feature;

use App\Models\Installation;
use App\Models\Product;
use App\Models\StockMovementLine;
use App\Models\StockReservation;
use App\Models\TaxRate;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WorkOrder;
use App\Services\Inventory\StockLedger;
use App\Services\Inventory\WorkOrderMaterialConsumer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class MaterialKitLockConcurrencyTest extends TestCase
{
    public function test_factory_and_ledger_complete_with_real_service_locks(): void
    {
        if (DB::getDriverName() !== 'pgsql' || config('database.connections.pgsql.host') !== '/tmp/arevantes-auth-pg-socket' || DB::connection()->getDatabaseName() !== 'arevantes_assignment_test') {
            $this->markTestSkipped('Requires marked disposable PostgreSQL.');
        }
        $this->assertSame('arevantes:assignment:synthetic-disposable:v1', DB::selectOne("SELECT shobj_description(oid,'pg_database') AS marker FROM pg_database WHERE datname=current_database()")->marker);
        $this->artisan('migrate:fresh', ['--force' => true])->assertSuccessful();
        $user = User::factory()->create(['role' => 'admin']);
        $installation = Installation::create(['service_type' => 'solar', 'status' => 'scheduled', 'site_address_line_1' => 'Synthetic']);
        $warehouse = Warehouse::create(['code' => 'RACE-REAL', 'name' => 'Synthetic', 'is_active' => true, 'is_usable' => true]);
        $product = Product::create(['type' => 'product', 'name' => 'Synthetic', 'unit_id' => Unit::firstOrFail()->id, 'tax_rate_id' => TaxRate::firstOrFail()->id, 'sale_price' => 10, 'cost_price' => 5, 'track_stock' => true, 'track_serials' => false, 'is_active' => true]);
        app(StockLedger::class)->post(['type' => 'receipt', 'warehouse_id' => $warehouse->id, 'lines' => [['product_id' => $product->id, 'quantity' => 4, 'unit_cost' => 5]]], $user->id);
        $installation->materialRequirements()->create(['product_id' => $product->id, 'source' => 'manual', 'description' => 'Synthetic', 'planned_quantity' => 1, 'planned_unit_cost' => 5]);
        $directory = sys_get_temp_dir().'/factory-ledger-race-'.str()->uuid();
        File::makeDirectory($directory);
        $workers = [];
        try {
            foreach (['factory', 'ledger'] as $mode) {
                $args = ['mode' => $mode, 'directory' => $directory, 'installation_id' => $installation->id, 'warehouse_id' => $warehouse->id, 'product_id' => $product->id, 'user_id' => $user->id];
                $worker = new Process([PHP_BINARY, base_path('tests/Support/factory-ledger-race-worker.php'), json_encode($args, JSON_THROW_ON_ERROR)], base_path(), timeout: 30);
                $worker->start();
                $workers[] = $worker;
            }
            $deadline = microtime(true) + 10;
            while (count(glob($directory.'/ready-*')) < 2 && microtime(true) < $deadline) {
                usleep(10000);
            }
            $this->assertCount(2, glob($directory.'/ready-*'));
            file_put_contents($directory.'/go', 'go');
            foreach ($workers as $worker) {
                $worker->wait();
                $this->assertTrue($worker->isSuccessful(), $worker->getErrorOutput());
            }
            $this->assertCount(2, glob($directory.'/result-*'));
            $this->assertSame(5.0, (float) StockMovementLine::where('warehouse_id', $warehouse->id)->where('product_id', $product->id)->sum('quantity'));
            $this->assertSame(1.0, (float) StockReservation::where('installation_id', $installation->id)->where('status', 'active')->sum(DB::raw('quantity - consumed_quantity')));
        } finally {
            foreach ($workers as $worker) {
                if ($worker->isRunning()) {
                    $worker->stop();
                }
            }
            File::deleteDirectory($directory);
        }
    }

    public function test_kit_reservation_completes_while_consumption_holds_order_lock(): void
    {
        if (DB::getDriverName() !== 'pgsql' || config('database.connections.pgsql.host') !== '/tmp/arevantes-auth-pg-socket' || DB::connection()->getDatabaseName() !== 'arevantes_assignment_test') {
            $this->markTestSkipped('Requires marked disposable PostgreSQL.');
        }
        $this->assertSame('arevantes:assignment:synthetic-disposable:v1', DB::selectOne("SELECT shobj_description(oid,'pg_database') AS marker FROM pg_database WHERE datname=current_database()")->marker);
        $this->artisan('migrate:fresh', ['--force' => true])->assertSuccessful();
        $user = User::factory()->create(['role' => 'technician']);
        $installation = Installation::create(['service_type' => 'solar', 'status' => 'scheduled', 'site_address_line_1' => 'Synthetic']);
        $order = WorkOrder::create(['installation_id' => $installation->id, 'assigned_user_id' => $user->id, 'number' => 'KIT-RACE', 'title' => 'Synthetic', 'kind' => 'maintenance', 'status' => 'planned']);
        $warehouse = Warehouse::create(['code' => 'KIT', 'name' => 'Synthetic', 'is_active' => true, 'is_usable' => true]);
        $product = Product::create(['type' => 'product', 'name' => 'Synthetic', 'unit_id' => Unit::firstOrFail()->id, 'tax_rate_id' => TaxRate::firstOrFail()->id, 'sale_price' => 10, 'cost_price' => 5, 'track_stock' => true, 'track_serials' => false, 'is_active' => true]);
        app(StockLedger::class)->post(['type' => 'receipt', 'warehouse_id' => $warehouse->id, 'lines' => [['product_id' => $product->id, 'quantity' => 4, 'unit_cost' => 5]]], $user->id);
        $reservation = StockReservation::create(['installation_id' => $installation->id, 'work_order_id' => $order->id, 'warehouse_id' => $warehouse->id, 'product_id' => $product->id, 'quantity' => 1, 'consumed_quantity' => 0, 'status' => 'active']);
        $directory = sys_get_temp_dir().'/assignment-kit-'.str()->uuid();
        File::makeDirectory($directory);
        $worker = null;
        try {
            DB::statement("SET lock_timeout = '5s'");
            DB::beginTransaction();
            Installation::whereKey($installation->id)->lock('for no key update')->firstOrFail();
            $worker = new Process([PHP_BINARY, base_path('tests/Support/material-kit-lock-worker.php'), json_encode(['directory' => $directory, 'warehouse_id' => $warehouse->id, 'order_id' => $order->id, 'product_id' => $product->id], JSON_THROW_ON_ERROR)], base_path(), timeout: 30);
            $worker->start();
            $deadline = microtime(true) + 10;
            while (! file_exists($directory.'/ready') && $worker->isRunning() && microtime(true) < $deadline) {
                usleep(10000);
            }
            $this->assertFileExists($directory.'/ready', $worker->getErrorOutput());
            file_put_contents($directory.'/go', 'go');
            Warehouse::whereKey($warehouse->id)->lockForUpdate()->firstOrFail();
            WorkOrder::whereKey($order->id)->lock('for no key update')->firstOrFail();
            app(WorkOrderMaterialConsumer::class)->consume($order, $reservation, 1, null, $user->id);
            DB::commit();
            $worker->wait();
            $this->assertTrue($worker->isSuccessful(), $worker->getErrorOutput());
            $this->assertSame('1', file_get_contents($directory.'/result'));
            $this->assertSame('1.000', $reservation->fresh()->consumed_quantity);
            $this->assertSame(2, StockReservation::where('work_order_id', $order->id)->count());
            $this->assertDatabaseHas('stock_movements', ['work_order_id' => $order->id, 'type' => 'issue']);
            $this->assertSame(3.0, (float) StockMovementLine::where('warehouse_id', $warehouse->id)->where('product_id', $product->id)->sum('quantity'));
            $this->assertSame(1.0, (float) StockReservation::where('work_order_id', $order->id)->where('status', 'active')->sum(DB::raw('quantity - consumed_quantity')));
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
