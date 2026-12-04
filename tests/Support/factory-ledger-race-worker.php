<?php

use App\Services\Inventory\StockLedger;
use App\Services\Work\WorkOrderFactory;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Events\QueryExecuted;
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
if (! str_starts_with($args['directory'], sys_get_temp_dir().'/factory-ledger-race-') || ! in_array($args['mode'], ['factory', 'ledger'], true)) {
    exit(92);
}
DB::statement("SET lock_timeout = '5s'");
$paused = false;
DB::listen(function (QueryExecuted $event) use ($args, &$paused): void {
    $sql = strtolower($event->sql);
    $table = $args['mode'] === 'factory' ? '"installations"' : '"warehouses"';
    if ($paused || ! str_contains($sql, 'select') || ! str_contains($sql, $table) || ! str_contains($sql, 'for ')) {
        return;
    }
    $paused = true;
    file_put_contents($args['directory'].'/ready-'.$args['mode'], 'ready');
    $deadline = microtime(true) + 10;
    while (! file_exists($args['directory'].'/go') && microtime(true) < $deadline) {
        usleep(10000);
    }
    if (! file_exists($args['directory'].'/go')) {
        throw new RuntimeException('Barrier timed out.');
    }
});
if ($args['mode'] === 'factory') {
    app(WorkOrderFactory::class)->create(['installation_id' => $args['installation_id'], 'kind' => 'repair', 'title' => 'Synthetic'], $args['user_id']);
} else {
    app(StockLedger::class)->post(['type' => 'receipt', 'warehouse_id' => $args['warehouse_id'], 'installation_id' => $args['installation_id'], 'lines' => [['product_id' => $args['product_id'], 'quantity' => 1, 'unit_cost' => 5]]], $args['user_id']);
}
file_put_contents($args['directory'].'/result-'.$args['mode'], 'ok');
