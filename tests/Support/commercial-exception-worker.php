<?php

use App\Models\CommercialAgreementException;
use App\Models\User;
use App\Services\Commercial\ExceptionWorkflow;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! app()->environment('testing') || DB::getDriverName() !== 'pgsql' || config('database.connections.pgsql.host') !== '127.0.0.1' || ! str_ends_with(DB::connection()->getDatabaseName(), '_ops01_test') || DB::selectOne("SELECT shobj_description(oid,'pg_database') AS marker FROM pg_database WHERE datname=current_database()")->marker !== 'arevantes:ops01:synthetic-disposable:v1') {
    exit(90);
}
$data = json_decode($argv[1], true, flags: JSON_THROW_ON_ERROR);
$dir = $data['directory'];
if (! str_starts_with($dir, sys_get_temp_dir().'/arevantes-exception-race-')) {
    exit(91);
}
file_put_contents($dir.'/ready-'.getmypid(), 'ready');
$deadline = microtime(true) + 10;
while (! is_file($dir.'/go') && microtime(true) < $deadline) {
    usleep(10000);
}
if (! is_file($dir.'/go')) {
    exit(92);
}
try {
    app(ExceptionWorkflow::class)->approve(User::findOrFail($data['user_id']), CommercialAgreementException::findOrFail($data['exception_id']), 'Aprobación concurrente sintética', 0);
    file_put_contents($dir.'/result-'.getmypid(), 'ok');
} catch (ValidationException $exception) {
    file_put_contents($dir.'/result-'.getmypid(), 'blocked');
} catch (Throwable $exception) {
    fwrite(STDERR, $exception::class.': '.$exception->getMessage());
    exit(70);
}
