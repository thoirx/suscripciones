<?php

namespace App\Http\Controllers;

use App\Services\BudgetService;
use App\Services\Recurrence;
use App\Services\SubscriptionOverview;
use App\Support\MoneyAmount;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Muestra los límites en Perfil y valida los guardados desde las tres vistas. */
class BudgetController extends Controller
{
    public function profile(Request $request, Recurrence $recurrence, SubscriptionOverview $overview, BudgetService $budgets): View
    {
        $owner = $request->user();
        $today = $recurrence->todayFor($owner->timezone);
        $groups = $overview->forUser($owner, $today, 1, null)['groups'];
        $currencies = array_fill_keys(ProfileController::CURRENCIES, ['month' => 0]);
        $summaries = $budgets->summaries($owner, $today, $groups + $currencies);
        // Presenta las monedas utilizadas y los límites ya guardados. Análisis permite dar de alta otra moneda.
        $visible = array_fill_keys(['EUR', $owner->currency, ...array_keys($groups)], true);
        $summaries = array_filter($summaries, fn (array $budget, string $unit) => isset($visible[$unit])
            || $budget['limit'] !== null, ARRAY_FILTER_USE_BOTH);

        return view('budgets.profile', ['today' => $today, 'summaries' => $summaries]);
    }

    public function update(Request $request, BudgetService $budgets): RedirectResponse
    {
        try {
            $data = $request->validate([
                'period' => ['required', 'date_format:Y-m'],
                'user_id' => ['prohibited'],
                'limits' => ['required', 'array:'.implode(',', ProfileController::CURRENCIES)],
                'limits.*' => ['nullable', 'string', 'max:12'],
                'baseline' => ['required', 'array:'.implode(',', ProfileController::CURRENCIES)],
                'baseline.*' => ['nullable', 'integer', 'min:0', 'max:999999999'],
                'source' => ['required', Rule::in(['dashboard', 'analytics', 'profile'])],
                'currency' => ['nullable', Rule::in(ProfileController::CURRENCIES)],
                'horizon' => ['nullable', Rule::in(['3', '6', '12'])],
                'chart' => ['nullable', Rule::in(['line', 'bars'])],
                'saving' => ['nullable', Rule::in(range(0, 100, 5))],
            ], ['baseline.required' => __('budgets.reload_limits')]);

            $amounts = $baseline = $errors = [];
            foreach ($data['limits'] as $currency => $literal) {
                if ($literal === null || $literal === '') {
                    continue;
                }
                try {
                    $minor = MoneyAmount::fromInput($literal, $currency);
                    if ($minor > 9999999 * 10 ** MoneyAmount::scale($currency)) {
                        throw ValidationException::withMessages(['amount' => __('budgets.invalid_limit')]);
                    }
                    if (! array_key_exists($currency, $data['baseline'])) {
                        $errors['baseline'] = __('budgets.reload_limits');
                        continue;
                    }
                    $amounts[$currency] = $minor;
                    $raw = $data['baseline'][$currency];
                    $baseline[$currency] = $raw === null ? null : (int) $raw;
                } catch (ValidationException) {
                    $errors['limits.'.$currency] = __('budgets.invalid_limit');
                }
            }
            if ($errors || ! $amounts) {
                throw ValidationException::withMessages($errors ?: ['limits' => __('budgets.enter_limit')]);
            }
            $budgets->save($request->user(), $data['period'], $amounts, $baseline);
        } catch (ValidationException $error) {
            if ($request->expectsJson()) {
                throw $error;
            }
            // Solo se vuelve a mostrar texto inválido del campo. Los importes válidos se leen de nuevo
            // para que la pantalla nunca adopte el valor de una pestaña obsoleta como nuevo punto de partida.
            $errors = $error->errors();
            $values = array_intersect_key((array) $request->input('limits'), array_flip(ProfileController::CURRENCIES));
            $values = array_filter($values, fn ($value, $unit) => isset($errors['limits.'.$unit])
                && is_string($value) && strlen($value) <= 12, ARRAY_FILTER_USE_BOTH);

            return $this->returnTo($request)->withErrors($errors)->withInput(['limits' => $values])
                ->with('budget_failed_currency', $request->input('currency'));
        }

        return $this->returnTo($request)->with('status', __('budgets.saved'));
    }

    private function returnTo(Request $request): RedirectResponse
    {
        $currency = $request->input('currency');
        $filters = in_array($currency, ProfileController::CURRENCIES, true) ? ['currency' => $currency] : [];

        $filters += array_filter([
            'horizon' => in_array($request->input('horizon'), ['3', '6', '12'], true) ? $request->input('horizon') : null,
            'chart' => in_array($request->input('chart'), ['line', 'bars'], true) ? $request->input('chart') : null,
        ]);
        $scenario = $request->input('saving');
        $rates = array_map('strval', range(0, 100, 5));
        $saving = in_array($scenario, $rates, true) ? ['saving' => $scenario] : [];

        return match ($request->input('source')) {
            'dashboard' => to_route('dashboard', $filters),
            'analytics' => to_route('analytics', $filters + $saving),
            default => to_route('profile.budgets'),
        };
    }
}
