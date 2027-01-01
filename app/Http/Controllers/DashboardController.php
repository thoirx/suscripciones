<?php

namespace App\Http\Controllers;

use App\Services\BudgetService;
use App\Services\Recurrence;
use App\Services\SubscriptionOverview;
use App\Support\Csv;
use App\Support\MoneyAmount;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DashboardController extends Controller
{
    /** Valida el horizonte y el filtro. Los datos se consultan siempre con el titular de la sesión. */
    public function __invoke(Request $request, Recurrence $recurrence, SubscriptionOverview $overview, BudgetService $budgets): View
    {
        $filter = $this->filters($request);
        $months = $filter['months'];
        $owner = $request->user();
        $today = $recurrence->todayFor($owner->timezone);

        $data = $overview->forUser($owner, $today, $months, $filter['currency']);
        $renewalDates = $data['recent']->mapWithKeys(fn ($item) => [$item->id => $recurrence->next($item, $today)]);
        $renewalReasons = $data['recent']->mapWithKeys(fn ($item) =>
            [$item->id => $renewalDates[$item->id] ? null : $recurrence->missingReason($item, $today)]);

        // Los límites sin suscripciones no son grupos de previsión. Solo alimentan su tarjeta mensual.
        $visibleCurrencies = $filter['currency'] ? [$filter['currency']] : ProfileController::CURRENCIES;
        $budgetGroups = $data['groups'] + array_fill_keys($visibleCurrencies, ['month' => 0]);
        $budgetOverview = $budgets->summaries($owner, $today, $budgetGroups);
        $standaloneBudgets = array_filter(array_diff_key($budgetOverview, $data['groups']), fn (array $budget) => $budget['limit'] !== null);

        return view('dashboard.index', [
            ...$data,
            'renewalDates' => $renewalDates,
            'renewalReasons' => $renewalReasons,
            'today' => $today,
            'months' => $months,
            'currencyFilter' => $filter['currency'] ?? '',
            'chartMode' => $filter['chart'],
            'currencies' => ProfileController::CURRENCIES,
            'budgets' => $budgetOverview,
            'standaloneBudgets' => $standaloneBudgets,
            'firstName' => Str::before(trim($owner->name), ' '),
        ]);
    }

    /** Descarga las mismas ocurrencias que componen los meses de la gráfica. */
    public function export(Request $request, Recurrence $recurrence, SubscriptionOverview $overview): StreamedResponse
    {
        $filter = $this->filters($request);
        $owner = $request->user();
        $data = $overview->forUser($owner, $recurrence->todayFor($owner->timezone), $filter['months'], $filter['currency']);

        return response()->streamDownload(static function () use ($data): void {
            $output = fopen('php://output', 'wb');
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, [__('dashboard.csv_date'), __('calendar.service'), __('catalog.category'),
                __('subscriptions.table_amount'), __('account.currency')], ';', '"', '', "\r\n");
            foreach ($data['groups'] as $currency => $group) {
                foreach ($group['breakdown'] as $events) {
                    foreach ($events as $row) {
                        $item = $row['item'];
                        fputcsv($output, [$row['date']->toDateString(), Csv::spreadsheetText($item->name),
                            Csv::spreadsheetText($item->expenseCategory->label()),
                            MoneyAmount::input($item->amount_minor, $currency), $currency], ';', '"', '', "\r\n");
                    }
                }
            }
            fclose($output);
        }, 'zanevspace-'.$filter['months'].'M-'.($filter['currency'] ?? 'all').'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** El informe aplica los filtros de la página antes de consultar al titular. */
    private function filters(Request $request): array
    {
        $data = $request->validate([
            'horizon' => ['nullable', Rule::in(['3', '6', '12'])],
            'currency' => ['nullable', Rule::in(ProfileController::CURRENCIES)],
            'chart' => ['nullable', Rule::in(['line', 'bars'])],
        ]);

        return ['months' => (int) ($data['horizon'] ?? 6), 'currency' => $data['currency'] ?? null,
            'chart' => $data['chart'] ?? 'line'];
    }
}
