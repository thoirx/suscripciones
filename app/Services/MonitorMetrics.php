<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Escribe únicamente conteos por combinación de intervalo, señal, dimensión y tramo. */
final class MonitorMetrics
{
    public const STEP = 300;
    public const ROUTES = [
        'home', 'catalog.credits', 'catalog.trademarks', 'dashboard',
        'subscriptions.index', 'calendar', 'catalog.index', 'analytics',
    ];
    public const LATENCY = [5, 10, 25, 50, 100, 200, 300, 500, 750, 1000, 1500, 2500, 5000, 10000, 30000];
    public const VITAL_LIMITS = ['LCP' => 600000, 'INP' => 600000, 'CLS' => 10];
    public const VITAL_BOUNDS = [
        'LCP' => [0, 500, 1000, 1500, 2000, 2500, 3000, 4000, 6000, 10000, 60000],
        'INP' => [0, 50, 100, 150, 200, 300, 500, 750, 1000, 2000, 10000],
        'CLS' => [0, 10, 25, 50, 75, 100, 150, 250, 500, 1000, 5000],
    ];
    public const HEARTBEATS = ['laravel', 'database', 'scheduler', 'smtp'];

    public static function bucket(int $timestamp): int
    {
        return $timestamp - $timestamp % self::STEP;
    }

    public function request(string $route, int $httpStatus, float $milliseconds): void
    {
        if (! in_array($route, self::ROUTES, true) || $httpStatus < 100 || $httpStatus > 599
            || ! is_finite($milliseconds) || $milliseconds < 0) {
            return;
        }

        $bucket = self::bucket(CarbonImmutable::now('UTC')->timestamp);
        if (! $this->increment('request', $route, intdiv($httpStatus, 100), self::bin($milliseconds, self::LATENCY), $bucket)) {
            // Conserva una pérdida conocida si todavía es posible escribir. El testigo puede detectarla por
            // diferencia de conteos aunque esta segunda escritura también falle. La respuesta sigue su curso.
            $this->increment('coverage', 'http', 5, 0, $bucket);
        }
    }

    public function vital(string $name, float $value): void
    {
        if (! isset(self::VITAL_LIMITS[$name]) || ! is_finite($value) || $value < 0 || $value > self::VITAL_LIMITS[$name]) {
            return;
        }

        // LCP e INP se guardan en milisegundos. Para CLS los límites indican milésimas.
        $this->increment('vital', $name, 0, self::bin($name === 'CLS' ? $value * 1000 : $value, self::VITAL_BOUNDS[$name]));
    }

    public function heartbeat(string $source, bool $ok): void
    {
        if (in_array($source, self::HEARTBEATS, true)) {
            $this->increment('heartbeat', $source, $ok ? 2 : 5, 0);
        }
    }

    /**
     * Recibe un conteo completo de un observador HTTP independiente y de confianza para un tramo cerrado.
     * El llamador debe observar todas las respuestas del ámbito durante el tramo, con la misma definición
     * temporal y de rutas, y excluir las sondas. Un latido, una sonda puntual o el histograma no bastan.
     * El cero es una declaración explícita. Repetirla es idempotente y dos conteos distintos dejan conflicto.
     * No se acepta esta señal a través de peticiones web, ni se genera a partir del Scheduler.
     */
    public function attestHttpBucket(int $bucket, int $expectedRequests): void
    {
        if ($bucket < 0 || $bucket !== self::bucket($bucket) || $expectedRequests < 0 || $expectedRequests > 4_294_967_295
            || $bucket >= self::bucket(CarbonImmutable::now('UTC')->timestamp)) {
            throw new InvalidArgumentException('La cobertura HTTP requiere un tramo cerrado y un conteo válido.');
        }

        if (config('monitor.enabled')) {
            DB::table('monitor_buckets')->upsert([[
                'bucket' => $bucket, 'signal' => 'coverage', 'dimension' => 'http',
                'status_class' => 2, 'upper_bound' => $expectedRequests, 'samples' => 1,
            ]], ['bucket', 'signal', 'dimension', 'status_class', 'upper_bound'], ['samples']);
        }
    }

    /** El tramo que sigue al último límite se conserva por separado para que el p95 pueda indicarlo. */
    private static function bin(float $value, array $bounds): int
    {
        foreach ($bounds as $limit) {
            if ($value <= $limit) {
                return $limit;
            }
        }

        return end($bounds) + 1;
    }

    private function increment(string $signal, string $dimension, int $statusClass, int $bound, ?int $bucket = null): bool
    {
        if (! config('monitor.enabled')) {
            return true;
        }

        try {
            // Una sola instrucción atómica registra o suma la observación, también con varios procesos PHP.
            DB::table('monitor_buckets')->upsert([[
                'bucket' => $bucket ?? self::bucket(CarbonImmutable::now('UTC')->timestamp), 'signal' => $signal,
                'dimension' => $dimension, 'status_class' => $statusClass, 'upper_bound' => $bound, 'samples' => 1,
            ]], ['bucket', 'signal', 'dimension', 'status_class', 'upper_bound'], ['samples' => DB::raw('samples + 1')]);

            return true;
        } catch (QueryException) {
            // La captura es accesoria. Una tabla sin instalar o una caída de la base no cambia la respuesta.
            return false;
        }
    }

    /** Selecciona y borra un lote pequeño. La tarea de alta de la política deberá proporcionar el corte. */
    public function pruneBefore(CarbonImmutable $before, int $limit): int
    {
        if ($limit < 1 || $limit > 500) {
            throw new InvalidArgumentException('El lote debe contener de 1 a 500 filas.');
        }

        $cutoff = self::bucket($before->timestamp);

        return DB::transaction(function () use ($cutoff, $limit): int {
            $expired = DB::table('monitor_buckets')->where('bucket', '<', $cutoff)
                ->orderBy('bucket')->orderBy('id')->limit($limit)->lockForUpdate()->pluck('id');

            return DB::table('monitor_buckets')->where('bucket', '<', $cutoff)->whereIn('id', $expired)->delete();
        }, 3);
    }
}
