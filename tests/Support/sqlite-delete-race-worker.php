<?php

use App\Models\MobileOperation;
use App\Models\User;
use App\Services\Security\DeleteUserWithMobileReservations;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$database = config('database.connections.sqlite.database');
if (! app()->environment('testing') || DB::getDriverName() !== 'sqlite' || ! is_string($database) || ! str_starts_with($database, '/tmp/arevantes-sqlite-delete-race-') || @file_get_contents(dirname($database).'/.marker') !== 'synthetic-disposable-sqlite-v1') {
    exit(90);
}
$args = json_decode($argv[1], true, flags: JSON_THROW_ON_ERROR);
if ($args['directory'] !== dirname($database)) {
    exit(91);
}
DB::statement('PRAGMA busy_timeout = 250');
if (($args['action'] ?? '') === 'hold-write') {
    DB::beginTransaction();
    MobileOperation::create(['user_id' => $args['user_id'], 'key' => (string) Str::uuid(), 'method' => 'POST', 'path' => 'synthetic', 'response_status' => 102]);
    file_put_contents($args['directory'].'/ready', 'yes');
    $deadline = microtime(true) + 10;
    while (! file_exists($args['directory'].'/release') && microtime(true) < $deadline) {
        usleep(10000);
    }
    DB::commit();
    exit(0);
}
try {
    app(DeleteUserWithMobileReservations::class)->delete(User::findOrFail($args['user_id']));
    $result = 'deleted';
} catch (HttpExceptionInterface $exception) {
    $result = (string) $exception->getStatusCode();
}
file_put_contents($args['directory'].'/result', $result);
