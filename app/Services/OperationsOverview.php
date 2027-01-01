<?php

/* Nota de aprendizaje. Prepara estados y agregados para el panel. Las excepciones y destinos se excluyen del resultado. */

namespace App\Services;

use App\Enums\Operation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Presenta metadatos de ejecución y contadores de entrega. Excluye destinos, payloads y excepciones. */
final class OperationsOverview
{
    public function __construct(private SubscriptionAlerts $alerts) {}

    public function read(User $operator): array
    {
        $now = CarbonImmutable::now('UTC');
        $enabled = (bool) config('operations.enabled');
        $scheduled = $enabled && config('alerts.schedule');
        $slot = ScheduledOperations::slot($now->timestamp);
        $tick = DB::table('operation_scheduler')->where('id', 1)->value('last_tick_at');
        $scheduler = match (true) {
            ! $enabled => 'paused',
            $tick === null || CarbonImmutable::parse($tick, 'UTC')->lt($now->subMinutes(3)) => 'unobserved',
            default => 'recent',
        };
        $history = DB::table('operation_runs')->latest('id')->limit(12)
            ->get(['id','operation','source','status','requested_at','started_at','finished_at','counts']);
        $cycle = DB::table('operation_runs')->where('operation', Operation::Cycle->value)
            ->whereNotNull('started_at')->latest('id')->first(['started_at','finished_at','status']);
        $jobs = DB::table('jobs')->where('queue', ScheduledOperations::QUEUE);
        $failed = DB::table('failed_jobs')->where(['connection'=>ScheduledOperations::CONNECTION,'queue'=>ScheduledOperations::QUEUE]);
        $pending = (clone $jobs)->whereNull('reserved_at')->count();
        $running = $jobs->whereNotNull('reserved_at')->count();
        $failures = $failed->count();
        $lastFailure = $failed->max('failed_at');
        $successful = DB::table('operation_runs')->where('status','completed')
            ->where('finished_at', '>=', $now->subDay())->count();
        $dueRetry = $this->alerts->retryableEmail()->count();
        $active = DB::table('operation_runs')->whereIn('status',['queued','running'])->exists();
        $used = DB::table('operation_runs')->where('slot', $slot)->pluck('operation')->all();
        $channels = $this->channels();
        $email = $channels['email'];
        // Si un tramo tiene varios resultados, la vista conserva el peor y distingue un latido antiguo.
        $monitor = DB::table('monitor_buckets')->where(['signal'=>'heartbeat','dimension'=>'scheduler'])
            ->latest('bucket')->orderByDesc('status_class')->first(['bucket','status_class']);
        $monitorStatus = match (true) {
            ! config('monitor.enabled') => 'inactive',
            $monitor === null || (int) $monitor->bucket < $now->subMinutes(10)->timestamp => 'no_signal',
            (int) $monitor->status_class === 5 => 'failed',
            default => 'observed',
        };
        $date = fn ($value) => $value === null ? null : (is_numeric($value)
            ? CarbonImmutable::createFromTimestampUTC($value)
            : CarbonImmutable::parse($value, 'UTC'))->tz($operator->timezone)->locale(app()->getLocale());

        return [
            'enabled'=>$enabled, 'scheduled'=>$scheduled, 'slot'=>$slot, 'tick'=>$tick, 'scheduler'=>$scheduler,
            'history'=>$history, 'cycle'=>$cycle, 'pending'=>$pending, 'running'=>$running, 'failures'=>$failures,
            'lastFailure'=>$lastFailure, 'successful'=>$successful, 'dueRetry'=>$dueRetry, 'email'=>$email,
            'channels'=>$channels, 'monitor'=>$monitor, 'monitorStatus'=>$monitorStatus, 'date'=>$date, 'active'=>$active, 'used'=>$used,
            'nextCycle'=>$scheduled ? $date(CarbonImmutable::createFromTimestampUTC($slot + ScheduledOperations::SLOT_SECONDS)) : null,
        ];
    }

    /** Distingue intentos a tiempo, traspasos pendientes y resultados que exigen conciliación. */
    private function channels(): array
    {
        $empty = ['total'=>0,'pending'=>0,'retry'=>0,'sending'=>0,'sent'=>0,'failed'=>0,'uncertain'=>0,'skipped'=>0,'last'=>null];
        $channels = array_fill_keys(['email','telegram'], $empty);
        $groups = DB::table('alert_deliveries')->whereIn('channel', array_keys($channels))
            ->select('channel','status')->selectRaw('COUNT(*) AS total, MAX(sent_at) AS latest')
            ->groupBy('channel','status')->get();
        foreach ($groups as $row) {
            $channel = &$channels[$row->channel];
            $channel['total'] += (int) $row->total;
            if (array_key_exists($row->status, $empty) && ! in_array($row->status,['total','last'], true)) {
                $channel[$row->status] = (int) $row->total;
            }
            if ($row->status === 'sent') {
                $channel['last'] = $row->latest;
            }
            unset($channel);
        }

        return $channels;
    }
}
