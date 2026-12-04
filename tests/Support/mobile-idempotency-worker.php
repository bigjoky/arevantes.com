<?php

use App\Http\Middleware\EnsureMobileIdempotency;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! app()->environment('testing') || DB::getDriverName() !== 'pgsql' || config('database.connections.pgsql.host') !== '/tmp/arevantes-auth-pg-socket' || DB::connection()->getDatabaseName() !== 'arevantes_assignment_test' || DB::selectOne("SELECT shobj_description(oid,'pg_database') AS marker FROM pg_database WHERE datname=current_database()")->marker !== 'arevantes:assignment:synthetic-disposable:v1') {
    exit(90);
}
$args = json_decode($argv[1], true, flags: JSON_THROW_ON_ERROR);
if (! str_starts_with($args['directory'], sys_get_temp_dir().'/mobile-idem-race-')) {
    exit(91);
}
$request = Request::create('/synthetic-action', 'POST');
$request->headers->set('Idempotency-Key', $args['key']);
$request->setUserResolver(fn () => User::findOrFail($args['user_id']));
$response = app(EnsureMobileIdempotency::class)->handle($request, function () use ($args) {
    file_put_contents($args['directory'].'/action-'.$args['worker'], 'executed');
    $deadline = microtime(true) + 10;
    while (! file_exists($args['directory'].'/release') && microtime(true) < $deadline) {
        usleep(10000);
    }

    return response()->json(['result' => 'ok']);
});
file_put_contents($args['directory'].'/result-'.$args['worker'], (string) $response->getStatusCode());
