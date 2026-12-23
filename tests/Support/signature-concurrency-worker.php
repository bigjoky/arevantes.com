<?php

use App\Http\Controllers\WorkOrderController;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! app()->environment('testing') || DB::getDriverName() !== 'pgsql' || config('database.connections.pgsql.host') !== '/tmp/arevantes-auth-pg-socket' || DB::connection()->getDatabaseName() !== 'arevantes_assignment_test' || DB::selectOne("SELECT shobj_description(oid,'pg_database') AS marker FROM pg_database WHERE datname=current_database()")->marker !== 'arevantes:assignment:synthetic-disposable:v1') {
    exit(90);
}
$args = json_decode($argv[1], true, flags: JSON_THROW_ON_ERROR);
if (! str_starts_with($args['directory'], sys_get_temp_dir().'/signature-race-')) {
    exit(91);
}
config(['filesystems.private' => 'local', 'filesystems.disks.local.root' => $args['directory'].'/storage']);
Storage::forgetDisk('local');
DB::statement("SET application_name = 'arevantes_signature_".$args['worker']."'");
$user = User::findOrFail($args['user_id']);
$order = WorkOrder::findOrFail($args['order_id']);
auth()->setUser($user);
if ($args['pause']) {
    DB::listen(function ($event) use ($args): void {
        if (str_contains(strtolower($event->sql), 'work_orders') && str_contains(strtolower($event->sql), 'for update') && ! file_exists($args['directory'].'/locked')) {
            file_put_contents($args['directory'].'/locked', 'ready');
            $deadline = microtime(true) + 10;
            while (! file_exists($args['directory'].'/release') && microtime(true) < $deadline) {
                usleep(10000);
            }
        }
    });
}
if ($args['worker'] === 'web') {
    $request = Request::create('/signature', 'POST', ['signed_by_name' => 'Web', 'signature' => 'data:image/png;base64,'.base64_encode("\x89PNG\r\n\x1a\nweb")]);
    $request->setUserResolver(fn () => $user);
    app(WorkOrderController::class)->sign($request, $order);
} else {
    $request = Request::create('/signature', 'POST', ['signed_by_name' => 'Mobile'], [], ['signature' => UploadedFile::fake()->image('signature.png')]);
    $request->setUserResolver(fn () => $user);
    app(App\Http\Controllers\Api\Mobile\V1\WorkOrderController::class)->uploadSignature($request, $order);
}
file_put_contents($args['directory'].'/result-'.$args['worker'], 'ok');
