<?php

namespace App\Services;

use App\Enums\AccountStatus;
use App\Enums\Rank;
use App\Models\CatalogService;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Construye indicadores de solo lectura y evita mezclar auditoría de cuenta con tráfico web. */
class AdminOverview
{
    /** Horas por intervalo y número de puntos de cada período. */
    public const WINDOWS = ['24h' => [4, 6], '7d' => [24, 7], '30d' => [120, 6]];
    public const METRICS = ['users', 'registrations', 'pending', 'incidents'];

    public function __construct(private AccessAudit $audit) {}

    /** Las fechas se consultan en UTC y se formatean después en la zona del operador. */
    public function read(User $operator, string $range): array
    {
        [$hours, $length] = self::WINDOWS[$range];
        $end = CarbonImmutable::now('UTC')->startOfSecond()->addSecond();
        $boundaries = array_map(fn (int $point) => $end->subHours((2 * $length - $point) * $hours), range(0, 2 * $length));
        $accounts = DB::table('users');
        $pending = (clone $accounts)->where('status', AccountStatus::Approval);
        $incidents = DB::table('failed_jobs');
        $registrations = $this->buckets($accounts, 'created_at', $boundaries);
        $pendingBuckets = $this->buckets($pending, 'created_at', $boundaries);
        $failures = $this->buckets($incidents, 'failed_at', $boundaries);

        $priorUsers = $accounts->where('created_at', '<', $boundaries[0])->count();
        $users = [];
        foreach ($registrations as $registered) {
            $users[] = $priorUsers += $registered;
        }

        $metrics = [
            'users' => $this->metric($users, $boundaries, $operator, last($users), $users[$length - 1]),
            'registrations' => $this->metric($registrations, $boundaries, $operator),
            'pending' => $this->metric($pendingBuckets, $boundaries, $operator, (clone $pending)->count()),
            'incidents' => $this->metric($failures, $boundaries, $operator),
        ];

        return [
            'metrics' => $metrics,
            'events' => $this->audit->overviewEvents($boundaries[$length], $end),
            'failures' => $incidents->where('failed_at', '>=', $boundaries[$length])->where('failed_at', '<', $end)
                ->orderByDesc('failed_at')->limit(8)->pluck('failed_at'),
            'services' => CatalogService::query()->count(),
            'roles' => count(Rank::cases()),
            'databaseMs' => $this->databaseTime(),
            'queuedJobs' => DB::table('jobs')->count(),
            'deliveryIssues' => DB::table('alert_deliveries')->whereIn('status', ['failed', 'uncertain'])->count(),
            'scheduled' => (bool) config('alerts.schedule'),
        ];
    }

    /** Los límites semiabiertos cuentan una fila exactamente una vez en ambos motores. */
    private function buckets(Builder $source, string $field, array $bounds): array
    {
        $aggregates = [];
        $bindings = [];
        for ($i = 0; $i < count($bounds) - 1; $i++) {
            $aggregates[] = "COUNT(CASE WHEN $field >= ? AND $field < ? THEN 1 END) AS point_$i";
            $bindings[] = $bounds[$i];
            $bindings[] = $bounds[$i + 1];
        }
        $group = (clone $source)->where($field, '>=', $bounds[0])->where($field, '<', last($bounds))
            ->selectRaw(implode(', ', $aggregates), $bindings)->first();

        return array_map('intval', array_values((array) $group));
    }

    /** Entrega texto y coordenadas a Blade. El punto de cada intervalo representa su cierre. */
    private function metric(array $series, array $bounds, User $operator, ?int $value = null, ?int $prior = null): array
    {
        $length = intdiv(count($series), 2);
        [$before, $now] = array_chunk($series, $length);
        $value ??= array_sum($now);
        $prior ??= array_sum($before);
        $maximum = max(4, (int) ceil(max($series) / 4) * 4);
        $points = [];
        foreach ($now as $i => $count) {
            $date = $bounds[$length + $i + 1]->setTimezone($operator->timezone)->locale($operator->preferredLocale());
            $points[] = [
                'label' => $date->isoFormat('L LT'), 'tick' => $bounds[1]->diffInHours($bounds[0], true) < 24
                    ? $date->isoFormat('LT') : $date->isoFormat('D MMM'),
                'current' => $count, 'previous' => $before[$i],
                'x' => round(100 * $i / ($length - 1), 3),
                'y' => round(100 * (1 - $count / $maximum), 3),
            ];
        }
        $path = static fn (array $values, int $width, int $height): string => collect($values)
            ->map(fn (int $count, int $i) => ($i === 0 ? 'M' : 'L').round($width * $i / ($length - 1), 3)
                .' '.round($height * (1 - $count / $maximum), 3))->implode(' ');

        return [
            'value' => $value, 'prior' => $prior,
            'delta' => $prior > 0 ? round(100 * ($value - $prior) / $prior, 1) : null,
            'points' => $points, 'grid' => array_map(fn (int $i) => intdiv($maximum * $i, 4), [4, 3, 2, 1, 0]),
            'path' => $path($now, 720, 200), 'past' => $path($before, 720, 200),
            'spark' => $path($now, 120, 35),
        ];
    }

    /** Esta medida corresponde solo al SELECT efectivo de la base en esta visita. */
    private function databaseTime(): int
    {
        $start = hrtime(true);
        DB::selectOne('SELECT 1');

        return (int) round((hrtime(true) - $start) / 1_000_000);
    }
}
