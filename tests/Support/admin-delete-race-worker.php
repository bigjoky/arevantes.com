<?php

use App\Models\User;
use App\Services\Security\DeleteUserWithMobileReservations;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! app()->environment('testing') || DB::getDriverName() !== 'pgsql' || config('database.connections.pgsql.host') !== '/tmp/arevantes-auth-pg-socket' || DB::connection()->getDatabaseName() !== 'arevantes_assignment_test' || DB::selectOne("SELECT shobj_description(oid,'pg_database') AS marker FROM pg_database WHERE datname=current_database()")->marker !== 'arevantes:assignment:synthetic-disposable:v1') {
    exit(90);
}
$args = json_decode($argv[1], true, flags: JSON_THROW_ON_ERROR);
if (! str_starts_with($args['directory'], sys_get_temp_dir().'/admin-race-')) {
    exit(91);
}
DB::statement("SET application_name = 'arevantes_admin_".$args['name']."'");
if ($args['name'] === 'first') {
    DB::listen(function ($event) use ($args): void {
        if (str_contains(strtolower($event->sql), 'permission_profiles') && str_contains(strtolower($event->sql), 'for update') && ! file_exists($args['directory'].'/locked')) {
            file_put_contents($args['directory'].'/locked', 'yes');
            $deadline = microtime(true) + 10;
            while (! file_exists($args['directory'].'/release') && microtime(true) < $deadline) {
                usleep(10000);
            }
        }
    });
}
try {
    $user = User::findOrFail($args['user_id']);
    if (($args['action'] ?? 'delete') === 'demote') {
        $result = (string) Artisan::call('user:role', ['email' => $user->email, 'role' => 'technician']);
    } else {
        app(DeleteUserWithMobileReservations::class)->delete($user);
        $result = 'deleted';
    }
} catch (HttpExceptionInterface $exception) {
    $result = (string) $exception->getStatusCode();
}
file_put_contents($args['directory'].'/result-'.$args['name'], $result);
