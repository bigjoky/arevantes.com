<?php

// Run from the repository root: php scripts/local/activate-ctrl01.php
// This script only accepts the named development database on a loopback host.
use App\Http\Controllers\EconomicReviewController;
use App\Models\EconomicReview;
use App\Models\Installation;
use App\Models\User;
use App\Services\Backup\PostgresConnection;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$root = dirname(__DIR__, 2);
chdir($root);
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

try {
    if (! $app->environment('local') || $app->configurationIsCached()) {
        throw new RuntimeException('Solo admite APP_ENV=local y configuración sin caché.');
    }
    $connection = new PostgresConnection;
    $parameters = $connection->parameters(config('database.default'));
    if (! in_array($parameters['host'], ['127.0.0.1', 'localhost', '::1'], true) || $parameters['database'] !== 'arevantes') {
        throw new RuntimeException('Solo admite PostgreSQL de desarrollo local: arevantes.');
    }
    $directory = storage_path('app/private/ctrl01');
    if (! is_dir($directory)) {
        mkdir($directory, 0700, true);
    }
    $lock = fopen($directory.'/activation.lock', 'c');
    if (! flock($lock, LOCK_EX | LOCK_NB)) {
        throw new RuntimeException('Ya existe otra activación CTRL-01 en curso.');
    }
    $run = function (array $arguments, array $environment = []) use ($root, $connection, $parameters): void {
        $process = new Process($arguments, $root, array_merge($connection->processEnvironment($parameters), $environment));
        $process->setTimeout(240);
        $process->mustRun(function ($type, $buffer): void {
            echo $buffer;
        });
    };
    $temporary = 'ctrl01_test_'.date('YmdHis').'_'.bin2hex(random_bytes(3));
    $backup = $directory.'/arevantes-before-ctrl01-'.date('YmdHis').'.dump';
    echo "1/5 · Respaldo de arevantes\n";
    $run(['pg_dump', ...$connection->processArguments($parameters), '--format=custom', '--file='.$backup]);
    chmod($backup, 0600);
    $run(['pg_restore', '--list', $backup]);
    echo "2/5 · Restauración en base temporal: $temporary\n";
    $client = ['--host='.$parameters['host'], '--port='.$parameters['port'], '--username='.$parameters['username'], '--no-password'];
    $run(['createdb', ...$client, $temporary]);
    $run(['pg_restore', ...$client, '--dbname='.$temporary, '--no-owner', '--no-privileges', '--exit-on-error', $backup]);
    $environment = [
        'APP_ENV' => 'testing', 'APP_CONFIG_CACHE' => '/tmp/ctrl01-no-config-cache-'.$temporary.'.php',
        'DB_CONNECTION' => 'pgsql', 'DB_URL' => '', 'DATABASE_URL' => '',
        'DB_HOST' => $parameters['host'], 'DB_PORT' => $parameters['port'],
        'DB_DATABASE' => $temporary, 'DB_USERNAME' => $parameters['username'], 'DB_PASSWORD' => $parameters['password'],
        'DB_SSLMODE' => $parameters['sslmode'], 'MAIL_MAILER' => 'array', 'CACHE_STORE' => 'array',
        'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync',
    ];
    $migration = 'database/migrations/2026_11_16_230000_create_economic_reviews.php';
    echo "3/5 · Ensayo de migración y pruebas focalizadas en PostgreSQL temporal\n";
    $run([PHP_BINARY, 'artisan', 'migrate', '--path='.$migration, '--force'], $environment);
    // RefreshDatabase only runs in the uniquely named temporary database above.
    $run([PHP_BINARY, 'artisan', 'test', '--compact', 'tests/Feature/EconomicReviewTest.php'], $environment);
    echo "4/5 · Aplicación exclusiva de la migración CTRL-01 a arevantes\n";
    $run([PHP_BINARY, 'artisan', 'migrate', '--path='.$migration, '--force']);
    echo "5/5 · Preparación idempotente de datos sintéticos DEMO-CTRL01\n";
    $admin = User::where('role', 'admin')->get()->first(fn (User $user) => Gate::forUser($user)->allows('manage-admin'));
    if (! $admin) {
        throw new RuntimeException('Esquema aplicado; no se crearon ejemplos porque falta un administrador autorizado.');
    }
    Auth::onceUsingId($admin->id);
    DB::transaction(function () use ($admin): void {
        $installation = Installation::where('project_reference', 'DEMO-CTRL01')->first();
        if (! $installation) {
            $installation = Installation::withoutEvents(fn () => Installation::create([
                'project_reference' => 'DEMO-CTRL01', 'site_name' => 'DEMO-CTRL01 instalación ficticia',
                'site_address_line_1' => 'DEMO-CTRL01 dirección ficticia', 'service_type' => 'solar', 'status' => 'lead',
            ]));
        }
        foreach ([['in', '150.00', 'Entrada de prueba', 'documentation'], ['out', '45.00', 'Material pendiente de justificante', 'documentation'], ['out', '25.00', 'Revisión contable de prueba', 'accounting']] as [$type, $amount, $concept, $status]) {
            $concept = 'DEMO-CTRL01 '.$concept;
            if (EconomicReview::where('concept', $concept)->exists()) {
                continue;
            }
            $request = Request::create('/administration/economic-review', 'POST', [
                'operation_key' => (string) Str::uuid(), 'type' => $type, 'effective_date' => today()->format('Y-m-d'),
                'amount' => $amount, 'concept' => $concept, 'method' => 'cash', 'third_party' => 'DEMO-CTRL01 tercero ficticio',
                'installation_id' => $installation->id, 'document_reference' => 'DEMO-CTRL01',
                'notes' => 'Ejemplo sintético. Sin efecto sobre saldos, facturas ni contabilidad oficial.',
                'document_status' => 'pending', 'status' => $status, 'needs_correction' => $status === 'accounting',
                'review_reason' => $status === 'accounting' ? 'DEMO-CTRL01 comprobar tratamiento antes de usar los circuitos oficiales.' : null,
            ]);
            $request->setUserResolver(fn () => $admin);
            app(EconomicReviewController::class)->store($request);
        }
    });
    echo "Activación local completada. No equivale a aceptación visual.\n";
    echo "URL: http://localhost:8000/administration/economic-review\n";
    echo "Respaldo restaurado: $backup\nBase temporal conservada: $temporary\n";
    exit(0);
} catch (Throwable $error) {
    fwrite(STDERR, 'CTRL-01 detenido: '.$error->getMessage()."\nNo se continúa tras un paso fallido.\n");
    exit(1);
}
