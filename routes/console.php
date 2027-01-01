<?php

/* Nota de aprendizaje. Programa avisos y el latido local cuando su configuración los habilita. */

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Schedule;
use App\Services\AlertPreferences;
use App\Services\MonitorMetrics;
use App\Services\ScheduledOperations;
use App\Services\SubscriptionAlerts;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('zanev:alerts-dispatch {--limit=100}', function () {
    if (! app(AlertPreferences::class)->available()) {
        $this->error('Alert storage is unavailable.');

        return 1;
    }
    $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 500]]);
    if ($limit === false) {
        $this->error('Delivery limit must be between 1 and 500.');

        return 1;
    }
    $service = app(SubscriptionAlerts::class);
    $this->line(json_encode(['created' => $service->generate(), 'deliveries' => $service->dispatch($limit)], JSON_THROW_ON_ERROR));

    return 0;
})->purpose('Generate due subscription alerts and deliver a bounded batch');

Schedule::command('zanev:alerts-dispatch')->everyFiveMinutes()->withoutOverlapping(10)
    ->when(fn () => config('alerts.schedule') && ! config('operations.enabled'));

Artisan::command('zanev:operations-tick', function (ScheduledOperations $operations): int {
    if (! config('operations.enabled')) {
        return 0;
    }

    $operations->tick();
    // El proceso tiene argumentos fijos, consume a lo sumo un trabajo y termina. El panel nunca lo invoca.
    $worker = new Process([
        PHP_BINARY, base_path('artisan'), 'queue:work', ScheduledOperations::CONNECTION,
        '--queue='.ScheduledOperations::QUEUE, '--once', '--tries=1', '--quiet',
    ], base_path(), timeout: 120);
    try {
        $code = $worker->run();
    } catch (ProcessTimedOutException) {
        $code = 1;
    }
    if ($code !== 0) {
        $this->error('Operations worker did not finish normally.');
    }

    return $code;
})->purpose('Record a scheduler tick and consume one approved operations job');

Schedule::command('zanev:operations-tick')->everyMinute()->when(fn () => config('operations.enabled'));

Artisan::command('zanev:monitor-heartbeat', function (MonitorMetrics $metrics): int {
    if (! config('monitor.enabled')) {
        return 0;
    }

    // El latido demuestra la ejecución de esta tarea; el SELECT comprueba la conexión local.
    try {
        DB::selectOne('SELECT 1');
    } catch (QueryException) {
        $this->error('Monitor database probe unavailable.');

        return 1;
    }
    $metrics->heartbeat('database', true);
    $metrics->heartbeat('scheduler', true);

    return 0;
})->purpose('Record a local scheduler heartbeat and database probe');

Schedule::command('zanev:monitor-heartbeat')->everyFiveMinutes()->when(fn () => config('monitor.enabled'));

Artisan::command('zanev:private-catalog {package?} {--disable=} {--restore=}', function () {
    $this->line((string) app(\App\Services\PrivateCatalog::class)->apply(
        $this->argument('package'), $this->option('disable'), $this->option('restore')
    ));
});
