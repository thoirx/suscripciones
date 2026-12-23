<?php

namespace App\Http\Controllers;

use App\Services\Recurrence;
use App\Services\SubscriptionOverview;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request, Recurrence $recurrence, SubscriptionOverview $overview): View
    {
        $filter = $request->validate([
            'horizon' => ['nullable', Rule::in(['3', '6', '12'])],
            'currency' => ['nullable', Rule::in(ProfileController::CURRENCIES)],
            'chart' => ['nullable', Rule::in(['line', 'bars'])],
        ]);
        $months = (int) ($filter['horizon'] ?? 6);
        $today = $recurrence->todayFor($request->user()->timezone);

        $data = $overview->forUser($request->user(), $today, $months, $filter['currency'] ?? null);
        $renewalDates = $data['recent']->mapWithKeys(fn ($item) => [$item->id => $recurrence->next($item, $today)]);
        $renewalReasons = $data['recent']->mapWithKeys(fn ($item) =>
            [$item->id => $renewalDates[$item->id] ? null : $recurrence->missingReason($item, $today)]);

        return view('dashboard.index', [
            ...$data,
            'renewalDates' => $renewalDates,
            'renewalReasons' => $renewalReasons,
            'today' => $today,
            'months' => $months,
            'currencyFilter' => $filter['currency'] ?? '',
            'chartMode' => $filter['chart'] ?? 'line',
            'currencies' => ProfileController::CURRENCIES,
        ]);
    }
}
