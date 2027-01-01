<?php

namespace App\Http\Controllers;

use App\Services\MonitorMetrics;
use App\Services\MonitorOverview;
use App\Services\MonitorSeries;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** Separa el lector administrativo de la entrada anónima y acotada de vitales. */
final class MonitorController extends Controller
{
    public function index(Request $request, MonitorSeries $series): JsonResponse
    {
        return response()->json($series->read($this->window($request), CarbonImmutable::now('UTC')))
            ->header('Cache-Control', 'private, no-store');
    }

    /** La navegación y el fragmento de refresco comparten autorización, lectura y plantillas. */
    public function show(Request $request, MonitorOverview $overview): Response
    {
        $partial = $request->header('X-Monitor-Snapshot') === '1';

        return response()->view($partial ? 'admin.monitor.snapshot' : 'admin.monitor.index',
            $overview->read($this->window($request), CarbonImmutable::now('UTC'), $request->user()))
            ->header('Vary', 'X-Monitor-Snapshot')
            ->header('Cache-Control', 'private, no-store');
    }

    private function window(Request $request): string
    {
        return $request->validate(['window' => ['nullable', Rule::in(array_keys(MonitorSeries::WINDOWS))]])['window'] ?? '24h';
    }

    public function vital(Request $request, MonitorMetrics $metrics): Response
    {
        abort_unless(config('monitor.enabled'), 404);

        // Se leen solo dos campos tipados del cuerpo. No se conserva el documento ni se devuelve al cliente.
        abort_unless($request->isJson() && strlen($request->getContent()) <= 128, 422);
        $data = $request->json()->all();
        $name = $data['metric'] ?? null;
        $value = $data['value'] ?? null;
        abort_unless(count($data) === 2 && is_string($name) && isset(MonitorMetrics::VITAL_LIMITS[$name])
            && (is_int($value) || is_float($value)) && is_finite($value) && $value >= 0
            && $value <= MonitorMetrics::VITAL_LIMITS[$name], 422);
        $metrics->vital($name, $value);

        return response()->noContent()->header('Cache-Control', 'no-store');
    }
}
