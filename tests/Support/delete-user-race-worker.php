<?php

use App\Models\User;
use App\Services\Security\DeleteUserWithMobileReservations;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! app()->environment('testing') || DB::getDriverName() !== 'pgsql' || config('database.connections.pgsql.host') !== '/tmp/arevantes-auth-pg-socket' || DB::connection()->getDatabaseName() !== 'arevantes_assignment_test' || DB::selectOne("SELECT shobj_description(oid,'pg_database') AS marker FROM pg_database WHERE datname=current_database()")->marker !== 'arevantes:assignment:synthetic-disposable:v1') {
    exit(90);
}
$args = json_decode($argv[1], true, flags: JSON_THROW_ON_ERROR);
if (! str_starts_with($args['directory'], sys_get_temp_dir().'/delete-user-race-')) {
    exit(91);
}
DB::statement("SET application_name = 'arevantes_delete_user_race'");
$user = User::findOrFail($args['user_id']);
file_put_contents($args['directory'].'/ready', 'ready');
try {
    app(DeleteUserWithMobileReservations::class)->delete($user);
    $result = 'deleted';
} catch (HttpExceptionInterface $exception) {
    $result = (string) $exception->getStatusCode();
}
file_put_contents($args['directory'].'/result', $result);
