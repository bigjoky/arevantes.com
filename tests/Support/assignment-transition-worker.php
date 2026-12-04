<?php

use App\Http\Controllers\Api\Mobile\V1\WorkOrderController;
use App\Models\Person;
use App\Models\StockReservation;
use App\Models\TimeEntry;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderChecklistItem;
use App\Services\HumanResources\LeaveCoverageService;
use App\Services\Inventory\WorkOrderMaterialConsumer;
use App\Services\Work\WorkOrderEvidenceRequirements;
use App\Services\Work\WorkOrderStateManager;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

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
if (! str_starts_with($args['directory'], sys_get_temp_dir().'/assignment-race-')) {
    exit(92);
}
$order = WorkOrder::findOrFail($args['order_id']);
if ($order->assigned_user_id !== $args['user_id']) {
    exit(93);
}
DB::statement("SET application_name = 'arevantes_assignment_race_worker'");
$action = $args['action'] ?? 'status';
$payload = match ($action) {
    'complete' => ['completion_notes' => 'Synthetic'],
    'checklist' => ['completed' => true],
    'timer' => [],
    'arrival' => ['latitude' => 40, 'longitude' => -3, 'arrived_at' => now()->subMinute()->toIso8601String()],
    'material' => ['quantity' => 1],
    'signature' => ['signed_by_name' => 'Synthetic'],
    default => ['status' => 'blocked', 'blocked_reason' => 'Synthetic'],
};
$files = match ($action) {
    'attachment' => ['file' => UploadedFile::fake()->image('synthetic.png')],
    'signature' => ['signature' => UploadedFile::fake()->image('signature.png')],
    default => [],
};
$request = Request::create('/api/mobile/v1/work-orders/'.$order->id.'/'.$action, 'PATCH', $payload, [], $files);
$request->setUserResolver(fn () => User::findOrFail($args['user_id']));
file_put_contents($args['directory'].'/ready', 'ready');
try {
    $controller = app(WorkOrderController::class);
    if ($action === 'complete') {
        $controller->complete($request, $order, app(WorkOrderStateManager::class));
    } elseif ($action === 'checklist') {
        $controller->updateChecklist($request, $order, WorkOrderChecklistItem::findOrFail($args['item_id']));
    } elseif ($action === 'timer') {
        $controller->stopTimer($request, TimeEntry::findOrFail($args['entry_id']));
    } elseif ($action === 'arrival') {
        $controller->recordArrival($request, $order);
    } elseif ($action === 'material') {
        $controller->consumeMaterial($request, $order, StockReservation::findOrFail($args['reservation_id']), app(WorkOrderMaterialConsumer::class));
    } elseif ($action === 'leave') {
        auth()->setUser(User::findOrFail($args['user_id']));
        $batch = WorkOrder::whereKey([$order->id, $args['batch_order_id']])->orderBy('id')->get();
        app(LeaveCoverageService::class)->reassign($batch, Person::with('user')->findOrFail($args['substitute_person_id']));
    } elseif ($action === 'attachment') {
        $controller->uploadAttachment($request, $order, app(WorkOrderEvidenceRequirements::class));
    } elseif ($action === 'signature') {
        $controller->uploadSignature($request, $order);
    } else {
        $controller->changeStatus($request, $order, app(WorkOrderStateManager::class));
    }
    $result = 'allowed';
} catch (HttpExceptionInterface $exception) {
    $result = (string) $exception->getStatusCode();
}
file_put_contents($args['directory'].'/result', $result);
