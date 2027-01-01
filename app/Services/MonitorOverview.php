<?php

namespace App\Services;

use App\Models\User;
use Carbon\CarbonImmutable;

/** Prepara la comparación de dos ventanas adyacentes para el monitor administrativo. Solo lee agregados. */
final class MonitorOverview
{
    private const METRICS = ['requests', 'visits', 'p95', 'errors'];
    private const STYLES = [
        'requests'=>['activity', '#59efc2'], 'visits'=>['mouse-pointer-click', '#77adff'],
        'p95'=>['timer', '#b19aff'], 'errors'=>['triangle-alert', '#ffbd75'],
    ];

    public function __construct(private MonitorSeries $series) {}

    /** El inicio UTC de la ventana actual delimita la anterior, sin solapes ni datos del último tramo abierto. */
    public function read(string $window, CarbonImmutable $now, User $operator): array
    {
        $current = $this->series->read($window, $now);
        $previous = $this->series->read($window, CarbonImmutable::createFromTimestampUTC($current['from']));
        $totals = $this->totals($current);
        $baseline = $this->totals($previous);
        $date = fn (int $timestamp) => CarbonImmutable::createFromTimestampUTC($timestamp)
            ->tz($operator->timezone)->locale(app()->getLocale());

        $cards = [];
        foreach (self::METRICS as $key) {
            $cards[$key] = $this->card($key, $current, $previous, $totals, $baseline, $date);
        }

        // Los incidentes del monitor son avisos observados por intervalo. Su origen no prueba resolución.
        $incidents = array_filter(array_reverse($current['periods']),
            fn (array $period) => ($period['status'][5] ?? 0) > 0 || $period['http_loss_slots'] > 0);
        $routes = $current['routes'];
        uasort($routes, fn (array $a, array $b) => $b['requests'] <=> $a['requests']);

        return [
            'window'=>$window, 'windows'=>array_keys(MonitorSeries::WINDOWS),
            'cards'=>$cards, 'current'=>$current, 'previous'=>$previous,
            'totals'=>$totals, 'routes'=>$routes, 'incidents'=>$incidents, 'date'=>$date, 'refreshed'=>$date($now->timestamp),
        ];
    }

    /** Un total observado puede ser un recuento parcial. Si solo hay ceros parciales se mantiene la incógnita. */
    private function totals(array $series): array
    {
        $periods = $series['periods'];
        $states = array_column($periods, 'http_coverage');
        $coverage = count(array_unique($states)) === 1 ? $states[0] : 'incomplete';
        $observed = array_sum(array_column($periods, 'requests'));
        $status = [];
        foreach ($periods as $period) {
            foreach ($period['status'] as $class => $count) {
                $status[$class] = ($status[$class] ?? 0) + $count;
            }
        }

        return ['http_coverage'=>$coverage, 'requests'=>$observed > 0 || $coverage === 'complete' ? $observed : null,
            'p95'=>$series['p95'], 'status'=>$status];
    }

    private function value(string $metric, array $period): array
    {
        $value = match ($metric) {
            'requests' => $period['requests'],
            'errors' => $period['requests'] === null ? null : ($period['status'][5] ?? 0),
            'p95' => $period['p95']['upper_bound'] ?? null,
            'visits' => null,
        };

        return ['value'=>$value, 'state'=>$metric === 'visits' ? 'absent' : $period['http_coverage'],
            'overflow'=>$metric === 'p95' && ($period['p95']['overflow'] ?? false)];
    }

    private function card(string $key, array $now, array $before, array $totals, array $baseline, callable $date): array
    {
        [$icon, $color] = self::STYLES[$key];
        $total = $this->value($key, $totals);
        $prior = $this->value($key, $baseline);
        $scale = 4;
        $points = [];
        foreach ($now['periods'] as $i => $period) {
            $previous = $before['periods'][$i];
            $values = ['current'=>$this->value($key, $period), 'previous'=>$this->value($key, $previous)];
            $time = $date($period['to']);
            $points[] = $values + ['label'=>$time->isoFormat('L LT'), 'prior_label'=>$date($previous['to'])->isoFormat('L LT'),
                'tick'=>$now['window'] === '24h' ? $time->isoFormat('LT') : $time->isoFormat('D MMM')];
            $scale = max($scale, $values['current']['value'] ?? 0, $values['previous']['value'] ?? 0);
        }
        $scale = (int) ceil($scale / 4) * 4;
        $last = count($points) - 1;
        foreach ($points as $i => &$point) {
            $point['x'] = round(100 * $i / $last, 3);
            foreach (['current', 'previous'] as $period) {
                $value = $point[$period]['value'];
                $point[$period]['y'] = $value === null ? null : round(100 * (1 - $value / $scale), 3);
            }
        }
        unset($point);

        // Una variación porcentual requiere las dos ventanas completas y una base distinta de cero.
        $canCompare = $total['state'] === 'complete' && $prior['state'] === 'complete' && $total['value'] !== null
            && $prior['value'] > 0 && ! $total['overflow'] && ! $prior['overflow'];
        $delta = $canCompare ? round(100 * ($total['value'] - $prior['value']) / $prior['value'], 1) : null;

        return compact('icon', 'color', 'total', 'prior', 'delta', 'points') + [
            'grid'=>array_map(fn (int $i) => intdiv($scale, 4) * $i, [4, 3, 2, 1, 0]),
            'paths'=>['current'=>$this->paths($points, 'current'), 'previous'=>$this->paths($points, 'previous')],
        ];
    }

    /** Los huecos parten la curva. Los controles Bézier quedan entre muestras y no inventan extremos. */
    private function paths(array $points, string $key): array
    {
        $segments = [];
        $last = null;
        $start = null;
        foreach ($points as $point) {
            $y = $point[$key]['y'];
            if ($y === null) {
                $last = null;
                continue;
            }

            $x = round($point['x'] * 7.2, 2);
            $y = round($y * 2, 2);
            if ($last === null) {
                $start = $x;
                $segments[] = ['line'=>"M$x $y", 'fill'=>''];
            } else {
                [$left, $prior] = $last;
                $dx = round(($x - $left) * .38, 2);
                $i = array_key_last($segments);
                $segments[$i]['line'] .= 'C'.($left + $dx)." $prior ".($x - $dx)." $y $x $y";
                $segments[$i]['fill'] = $segments[$i]['line']." V200 H$start Z";
            }
            $last = [$x, $y];
        }

        return $segments;
    }
}
