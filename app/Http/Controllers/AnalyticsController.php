<?php

namespace App\Http\Controllers;

use App\Services\AnalyticsProjection;
use App\Services\BudgetService;
use App\Services\Recurrence;
use App\Services\SubscriptionOverview;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Análisis es una lectura de ocurrencias del titular. El escenario solo vive en esta consulta. */
class AnalyticsController extends Controller
{
    public function __invoke(Request $request, Recurrence $recurrence, SubscriptionOverview $overview,
        BudgetService $budgets, AnalyticsProjection $projection): View
    {
        $filter = $request->validate([
            'currency' => ['nullable', Rule::in(ProfileController::CURRENCIES)],
            'horizon' => ['nullable', Rule::in(['3', '6', '12'])],
            'chart' => ['nullable', Rule::in(['line', 'bars'])],
            'saving' => ['nullable', Rule::in(range(0, 100, 5))],
        ]);
        $owner = $request->user();
        $today = $recurrence->todayFor($owner->timezone);
        $currency = $filter['currency'] ?? $owner->currency;
        $months = (int) ($filter['horizon'] ?? 6);
        $mode = $filter['chart'] ?? 'line';
        $rate = (int) ($filter['saving'] ?? 10);
        $groups = $overview->forUser($owner, $today, $months, $currency)['groups'];

        // Una serie vacía permite explorar el análisis sin inventar suscripciones ni cargos.
        $keys = array_map(fn (int $offset) => $today->startOfMonth()->addMonths($offset)->format('Y-m'), range(0, $months - 1));
        $metrics = $groups[$currency] ?? [
            'month' => 0, 'year' => 0, 'forecast' => array_fill_keys($keys, 0),
            'forecast_total' => 0, 'breakdown' => array_fill_keys($keys, []), 'categories' => [],
        ];

        return view('budgets.analytics', [
            'today' => $today, 'currency' => $currency, 'currencies' => ProfileController::CURRENCIES,
            'budget' => $budgets->summaries($owner, $today, [$currency => $metrics])[$currency],
            'metrics' => $metrics, 'months' => $months, 'chartMode' => $mode,
            'spendingMap' => $projection->spendingMap($metrics['categories']),
            'scenarios' => $projection->scenarios($metrics['year'], $currency), 'saving' => $rate,
        ]);
    }
}
