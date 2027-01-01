<?php

namespace App\Services;

use App\Enums\AccountStatus;
use App\Models\Budget;
use App\Models\User;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Compara los límites del período con el equivalente mensual ya conciliado por SubscriptionOverview. */
class BudgetService
{
    public function __construct(private Recurrence $recurrence) {}

    /** Las claves de gastos definen las monedas que requiere la pantalla. */
    public function summaries(User $owner, CarbonImmutable $today, array $groups): array
    {
        $limits = Budget::ownedBy($owner)
            ->where('period', $today->startOfMonth()->toDateString())
            ->whereIn('currency', array_keys($groups))
            ->pluck('amount_minor', 'currency');

        $summaries = [];
        foreach ($groups as $currency => $group) {
            $limit = $limits->has($currency) ? (int) $limits[$currency] : null;
            $spent = $group['month'];
            $remaining = $limit === null ? null : max(0, $limit - $spent);
            $excess = $limit === null ? null : max(0, $spent - $limit);

            // Con límite cero y gasto positivo no hay un porcentaje finito. El exceso sí es exacto.
            $percent = match (true) {
                $limit === null, $limit === 0 && $spent > 0 => null,
                $limit === 0 => '0',
                default => (string) BigRational::of($spent)->multipliedBy(100)
                    ->dividedBy($limit)->toScale(0, RoundingMode::HalfUp),
            };

            $summaries[$currency] = [
                'spent' => $spent, 'limit' => $limit, 'remaining' => $remaining,
                'excess' => $excess, 'percent' => $percent,
                'progress' => $limit === 0 && $spent > 0 ? 100 : min(100, (int) $percent),
            ];
        }

        return $summaries;
    }

    /** El titular se deriva de la sesión y la clave compuesta permite repetir el guardado. */
    public function save(User $actor, string $month, array $amounts, array $baseline): void
    {
        DB::transaction(function () use ($actor, $month, $amounts, $baseline): void {
            $owner = User::query()->lockForUpdate()->findOrFail($actor->id);
            abort_unless($owner->status === AccountStatus::Active && $owner->hasVerifiedEmail()
                && $owner->auth_version === $actor->auth_version, 403);

            $period = $this->recurrence->todayFor($owner->timezone)->startOfMonth();
            if ($period->format('Y-m') !== $month) {
                throw ValidationException::withMessages(['period' => __('budgets.period_changed')]);
            }

            // El bloqueo del titular serializa la comparación y el guardado del lote.
            $current = Budget::ownedBy($owner)->where('period', $period->toDateString())
                ->whereIn('currency', array_keys($amounts))->lockForUpdate()->pluck('amount_minor', 'currency');
            $rows = [];
            foreach ($amounts as $currency => $amount) {
                $opened = $baseline[$currency];
                $stored = $current->has($currency) ? (int) $current[$currency] : null;
                // Un campo intacto en otra divisa y la repetición de un guardado son inocuos.
                if ($amount === $opened || $amount === $stored) {
                    continue;
                }
                if ($stored !== $opened) {
                    throw ValidationException::withMessages(['conflict' => __('budgets.limit_changed')]);
                }
                $rows[] = ['user_id' => $owner->id, 'period' => $period->toDateString(),
                    'currency' => $currency, 'amount_minor' => $amount];
            }
            if ($rows) {
                Budget::query()->upsert($rows, ['user_id', 'period', 'currency'], ['amount_minor']);
            }
        }, 3);
    }
}
