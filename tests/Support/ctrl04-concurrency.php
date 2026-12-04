<?php

// Only an isolated PostgreSQL restore. Never run against the usual database.
use App\Http\Controllers\EconomicReviewCaseController;
use App\Models\EconomicReview;
use App\Models\EconomicReviewCase;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! $app->environment('testing') || ! str_starts_with(DB::connection()->getDatabaseName(), 'ctrl04_')) {
    throw new RuntimeException('Only ctrl04_ temporary PostgreSQL.');
}
$call = function ($uid, $cid, $data) use ($app) {
    Auth::setUser(User::findOrFail($uid));
    $r = Request::create('/administration/economic-review/cases'.($cid ? '/'.$cid : ''), 'POST', $data);
    $app->instance('request', $r);
    $controller = app(EconomicReviewCaseController::class);

    return $cid ? $controller->action($r, EconomicReviewCase::findOrFail($cid)) : $controller->store($r);
};
if (($argv[1] ?? '') === 'worker') {
    $payload = json_decode(base64_decode($argv[2]), true);
    try {
        $call(...$payload);
        echo 'ok';
    } catch (ValidationException $e) {
        echo 'validation:'.implode(',', array_keys($e->errors()));
    }exit;
}
$admin = User::factory()->create(['role' => 'admin']);
$m = EconomicReview::create(['operation_key' => (string) Str::uuid(), 'fingerprint' => hash('sha256', Str::uuid()), 'type' => 'in', 'effective_date' => today(), 'amount' => '5', 'concept' => 'DEMO-CTRL04 concurrence', 'third_party' => 'DEMO-CTRL04', 'method' => 'cash', 'document_status' => 'pending', 'status' => 'documentation', 'needs_correction' => false, 'created_by' => $admin->id]);
$opening = ['action_key' => (string) Str::uuid(), 'kind' => 'income', 'movement_ids' => [$m->id], 'responsible_id' => $admin->id, 'description' => 'DEMO-CTRL04 concurrencia aislada'];
$race = function (array $first, array $second) use ($admin) {
    $procs = [];
    foreach ([$first, $second] as $payload) {
        $p = new Process([PHP_BINARY, __FILE__, 'worker', base64_encode(json_encode([$admin->id, ...$payload]))], dirname(__DIR__, 2));
        $p->setTimeout(40);
        $p->start();
        $procs[] = $p;
    }$out = [];
    foreach ($procs as $p) {
        $p->wait();
        if (! $p->isSuccessful()) {
            throw new RuntimeException($p->getErrorOutput().$p->getOutput());
        }$out[] = trim($p->getOutput());
    }sort($out);

    return $out;
};
$assert = function ($bool, $msg) {
    if (! $bool) {
        throw new RuntimeException($msg);
    }
};
$assert($race([null, $opening], [null, $opening]) === ['ok', 'ok'], 'Opening retries failed');
$c = EconomicReviewCase::where('operation_key', $opening['action_key'])->sole();
$assert(DB::table('economic_review_case_events')->where('case_id', $c->id)->count() === 1, 'Duplicate opening event');
$d = ['action_key' => (string) Str::uuid(), 'version' => 1, 'action' => 'transition', 'target' => 'analysis', 'reason' => 'DEMO-CTRL04 reintento simultáneo'];
$assert($race([$c->id, $d], [$c->id, $d]) === ['ok', 'ok'], 'Action retry failed');
$assert($c->fresh()->version === 2, 'Retry version');
$a = ['action_key' => (string) Str::uuid(), 'version' => 2, 'action' => 'proposal', 'proposal_action' => 'request_document', 'amount' => '5', 'responsible_id' => $admin->id, 'recommendation' => 'Solicitar documento por circuito oficial', 'reason' => 'DEMO-CTRL04 decisiones concurrentes'];
$b = [...$a, 'action_key' => (string) Str::uuid()];
$assert($race([$c->id, $a], [$c->id, $b]) === ['ok', 'validation:version'], 'Concurrent stale form accepted');
$assert($c->proposals()->count() === 1, 'Concurrent duplicate proposal');
$assert(DB::table('economic_review_case_events')->where('case_id', $c->id)->count() === 3, 'Concurrent event count');
echo "CTRL04 concurrencia: 3 carreras, 7 comprobaciones aprobadas.\n";
