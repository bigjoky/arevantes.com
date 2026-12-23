<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! app()->environment('testing') || DB::getDriverName() !== 'pgsql' || config('database.connections.pgsql.host') !== '/tmp/arevantes-auth-pg-socket' || DB::connection()->getDatabaseName() !== 'arevantes_assignment_test' || DB::selectOne("SELECT shobj_description(oid,'pg_database') AS marker FROM pg_database WHERE datname=current_database()")->marker !== 'arevantes:assignment:synthetic-disposable:v1') {
    exit(90);
}
$directory = $argv[1];
if (! str_starts_with($directory, sys_get_temp_dir().'/admin-race-')) {
    exit(91);
}
$deadline = microtime(true) + 10;
while (microtime(true) < $deadline) {
    $waiting = DB::selectOne("SELECT EXISTS (SELECT 1 FROM pg_stat_activity WHERE application_name = 'arevantes_admin_http' AND wait_event_type = 'Lock') AS waiting")->waiting;
    if ($waiting) {
        file_put_contents($directory.'/observed-http-wait', 'yes');
        file_put_contents($directory.'/release', 'go');
        exit(0);
    }
    usleep(10000);
}
exit(92);
