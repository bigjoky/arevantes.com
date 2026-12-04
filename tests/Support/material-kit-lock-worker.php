<?php

use App\Models\Warehouse;
use App\Models\WorkOrder;
use App\Services\Inventory\WorkOrderKitAllocator;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! app()->environment('testing') || DB::getDriverName() !== 'pgsql' || config('database.connections.pgsql.host') !== '/tmp/arevantes-auth-pg-socket' || DB::connection()->getDatabaseName() !== 'arevantes_assignment_test') {
    exit(90);
}
if (DB::selectOne("SELECT shobj_description(oid,'pg_database') AS marker FROM pg_database WHERE datname=current_database()")->marker !== 'arevantes:assignment:synthetic-disposable:v1') {
    exit(91);
}
$args = json_decode($argv[1], true, flags: JSON_THROW_ON_ERROR);
if (! str_starts_with($args['directory'], sys_get_temp_dir().'/assignment-kit-')) {
    exit(92);
}
DB::statement("SET lock_timeout = '5s'");
DB::transaction(function () use ($args): void {
    Warehouse::whereKey($args['warehouse_id'])->lockForUpdate()->firstOrFail();
    file_put_contents($args['directory'].'/ready', 'ready');
    $deadline = microtime(true) + 10;
    while (! file_exists($args['directory'].'/go') && microtime(true) < $deadline) {
        usleep(10000);
    }
    if (! file_exists($args['directory'].'/go')) {
        throw new RuntimeException('Barrier timed out.');
    }
    $count = app(WorkOrderKitAllocator::class)->reserveProducts(WorkOrder::findOrFail($args['order_id']), [['product_id' => $args['product_id'], 'quantity_per_visit' => 1]]);
    file_put_contents($args['directory'].'/result', (string) $count);
});
