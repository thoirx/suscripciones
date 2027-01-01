<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Proyecta series acotadas sin recuperar observaciones individuales ni promediar percentiles. */
final class MonitorSeries
{
    /** Segundos por punto y número de puntos. Solo se consultan intervalos de recogida cerrados. */
    public const WINDOWS = ['24h' => [14400, 6], '7d' => [86400, 7], '30d' => [432000, 6]];

    public function read(string $window, CarbonImmutable $now): array
    {
        [$step, $points] = self::WINDOWS[$window];
        $end = MonitorMetrics::bucket($now->timestamp);
        $start = $end - $step * $points;
        $enabled = (bool) config('monitor.enabled');
        $periods = [];
        for ($i = 0; $i < $points; ++$i) {
            $slot = $start + $i * $step;
            $periods[$slot] = ['from' => $slot, 'to' => $slot + $step, 'observed_slots' => 0,
                'expected_slots' => intdiv($step, MonitorMetrics::STEP), 'requests' => null, 'status' => [], 'p95' => null,
                'http_coverage' => 'absent', 'http_covered_slots' => 0, 'http_loss_slots' => 0];
        }

        $bounds = "bucket - ((bucket - ?) % ?) AS segment";
        $requestBins = $windowBins = $routeBins = $vitalBins = [];
        $heartbeats = array_fill_keys(MonitorMetrics::HEARTBEATS, null);
        if ($enabled) {
            // Una sola lectura reúne histogramas y cobertura para que ambos vean la misma versión de los datos.
            $buckets = $this->range($start, $end)->whereIn('signal', ['request', 'vital'])
                ->select('signal', 'dimension', 'status_class', 'upper_bound')
                ->selectRaw("$bounds, SUM(samples) AS observed, 0 AS loss_slots", [$start, $step])
                ->groupBy('segment', 'signal', 'dimension', 'status_class', 'upper_bound')
                ->unionAll($this->httpCoverage($start, $end, $bounds, $step))->get();
            foreach ($buckets as $row) {
                $count = (int) $row->observed;
                if ($row->signal === 'coverage') {
                    $periods[$row->segment]['http_covered_slots'] = $count;
                    $periods[$row->segment]['http_loss_slots'] = (int) $row->loss_slots;
                    continue;
                }

                $bin = (int) $row->upper_bound;
                if ($row->signal === 'vital') {
                    $vitalBins[$row->dimension][$bin] = ($vitalBins[$row->dimension][$bin] ?? 0) + $count;
                    continue;
                }

                $period = &$periods[(int) $row->segment];
                $status = (int) $row->status_class;
                $period['requests'] = ($period['requests'] ?? 0) + $count;
                $period['status'][$status] = ($period['status'][$status] ?? 0) + $count;
                $requestBins[$row->segment][$bin] = ($requestBins[$row->segment][$bin] ?? 0) + $count;
                $windowBins[$bin] = ($windowBins[$bin] ?? 0) + $count;
                $routeBins[$row->dimension][$bin] = ($routeBins[$row->dimension][$bin] ?? 0) + $count;
                unset($period);
            }

            // Conserva el contador de latidos del planificador como señal independiente de la captura HTTP.
            foreach ($this->range($start, $end)->where('signal', 'heartbeat')->where('dimension', 'scheduler')
                ->where('status_class', 2)->selectRaw("$bounds, COUNT(DISTINCT bucket) AS observed", [$start, $step])
                ->groupBy('segment')->get() as $row) {
                $periods[$row->segment]['observed_slots'] = (int) $row->observed;
            }

            foreach ($this->range($start, $end + MonitorMetrics::STEP)->where('signal', 'heartbeat')
                ->select('dimension', 'status_class')->selectRaw('MAX(bucket) AS observed')
                ->groupBy('dimension', 'status_class')->orderByDesc('observed')->orderByDesc('status_class')->get() as $row) {
                $heartbeats[$row->dimension] ??= ['bucket' => (int) $row->observed, 'ok' => (int) $row->status_class === 2];
            }
        }

        foreach ($periods as $slot => &$period) {
            if ($period['http_covered_slots'] === $period['expected_slots']) {
                $period['http_coverage'] = 'complete';
                $period['requests'] ??= 0;
            } elseif ($period['http_covered_slots'] > 0 || $period['http_loss_slots'] > 0 || $period['requests'] !== null) {
                $period['http_coverage'] = 'incomplete';
            }
            ksort($period['status'], SORT_NUMERIC);
            $period['p95'] = self::percentile($requestBins[$slot] ?? [], MonitorMetrics::LATENCY);
        }
        unset($period);

        $routes = [];
        foreach ($routeBins as $route => $bins) {
            $routes[$route] = ['requests' => array_sum($bins), 'p95' => self::percentile($bins, MonitorMetrics::LATENCY)];
        }
        ksort($routes);

        $vitals = [];
        foreach (MonitorMetrics::VITAL_BOUNDS as $name => $limits) {
            $bins = $vitalBins[$name] ?? [];
            $vitals[$name] = ['samples' => array_sum($bins), 'p75' => self::percentile($bins, $limits, 75)];
        }

        return ['enabled' => $enabled, 'window' => $window, 'from' => $start, 'to' => $end, 'periods' => array_values($periods),
            // El resumen conserva el p95 de todas las muestras, sin combinar percentiles.
            'p95' => self::percentile($windowBins, MonitorMetrics::LATENCY), 'routes' => $routes,
            'vitals' => $vitals, 'heartbeats' => $heartbeats, 'external_availability' => null];
    }

    private function range(int $start, int $end): Builder
    {
        return DB::table('monitor_buckets')->where('bucket', '>=', $start)->where('bucket', '<', $end);
    }

    /**
     * Coteja por cada tramo, sin cancelar déficits con excesos de otro tramo del mismo período.
     * Una escritura fallida, un desacuerdo entre testigos o un descuadre invalidan ese tramo.
     */
    private function httpCoverage(int $start, int $end, string $bounds, int $step): Builder
    {
        $slots = $this->range($start, $end)->whereIn('signal', ['request', 'coverage'])
            ->select('bucket')
            ->selectRaw("SUM(CASE WHEN `signal` = 'request' THEN samples ELSE 0 END) AS captured")
            ->selectRaw("SUM(CASE WHEN `signal` = 'coverage' AND status_class = 2 THEN 1 ELSE 0 END) AS attestations")
            ->selectRaw("MAX(CASE WHEN `signal` = 'coverage' AND status_class = 2 THEN upper_bound END) AS expected")
            ->selectRaw("MAX(CASE WHEN `signal` = 'coverage' AND status_class = 5 THEN 1 ELSE 0 END) AS failed")
            ->groupBy('bucket');

        return DB::query()->fromSub($slots, 'slots')
            ->selectRaw("'coverage' AS `signal`, 'http' AS dimension, 0 AS status_class, 0 AS upper_bound")
            ->selectRaw($bounds, [$start, $step])
            ->selectRaw('SUM(CASE WHEN failed = 0 AND attestations = 1 AND captured = expected THEN 1 ELSE 0 END) AS observed')
            ->selectRaw('SUM(CASE WHEN failed = 1 OR attestations > 1 OR captured <> expected THEN 1 ELSE 0 END) AS loss_slots')
            ->groupBy('segment');
    }

    /** Busca el rango ceil(N × percentil / 100). HTTP usa p95 y los vitales usan p75. */
    private static function percentile(array $bins, array $limits, int $percentile = 95): ?array
    {
        if ($bins === []) {
            return null;
        }

        $position = intdiv(array_sum($bins) * $percentile + 99, 100);
        $maximum = end($limits);
        ksort($bins, SORT_NUMERIC);
        foreach ($bins as $bound => $count) {
            $position -= $count;
            if ($position <= 0) {
                return ['upper_bound' => min($bound, $maximum), 'overflow' => $bound > $maximum];
            }
        }

        return null;
    }
}
