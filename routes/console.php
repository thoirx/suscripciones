<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use App\Services\AlertPreferences;
use App\Services\SubscriptionAlerts;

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
    ->when(fn () => config('alerts.schedule'));

Artisan::command('zanev:private-catalog {package?} {--disable=} {--restore=}', function () {
    $this->line((string) app(\App\Services\PrivateCatalog::class)->apply(
        $this->argument('package'), $this->option('disable'), $this->option('restore')
    ));
});
