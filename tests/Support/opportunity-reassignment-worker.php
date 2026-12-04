<?php

use App\Models\User;
use App\Models\Opportunity;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! app()->environment('testing') || DB::getDriverName() !== 'pgsql' || config('database.connections.pgsql.host') !== '/tmp/arevantes-auth-pg24-7NAdLU/socket' || DB::connection()->getDatabaseName() !== 'arevantes_auth_nov24_test') {
    exit(90);
}
if (DB::selectOne("SELECT shobj_description(oid,'pg_database') AS marker FROM pg_database WHERE datname=current_database()")->marker !== 'arevantes:opportunity-race:synthetic:v1') {
    exit(91);
}
$args = json_decode($argv[1], true, flags: JSON_THROW_ON_ERROR);
if (! str_starts_with($args['directory'], sys_get_temp_dir().'/opportunity-race-')) {
    exit(92);
}
if ($args['pause_before_write'] ?? false) {
    Opportunity::saving(function () use ($args): void {
        file_put_contents($args['directory'].'/before-write', 'ready');
        $deadline = microtime(true) + 8;
        while (! file_exists($args['directory'].'/resume') && microtime(true) < $deadline) {
            usleep(10000);
        }
        if (! file_exists($args['directory'].'/resume')) {
            throw new RuntimeException('Timed out before the opportunity write.');
        }
    });
}
$user = User::findOrFail($args['user']);
auth()->guard('web')->setUser($user);
$request = Request::create('/opportunities/'.$args['opportunity'], 'PUT', ['title' => 'Forbidden concurrent title', 'change_note' => 'Synthetic race'], server: ['HTTP_ACCEPT' => 'application/json']);
DB::statement("SET lock_timeout = '8s'");
file_put_contents($args['directory'].'/pid', (string) DB::selectOne('select pg_backend_pid() as pid')->pid);
$response = $app->make(HttpKernel::class)->handle($request);
file_put_contents($args['directory'].'/result', (string) $response->getStatusCode());
