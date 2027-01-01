<?php

namespace App\Services;

use App\Models\Subscription;
use App\Models\User;
use App\Support\MoneyAmount;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

class SubscriptionOverview
{
    public function __construct(private Recurrence $recurrence) {}

    /* Nota de aprendizaje.
     * Lee el conjunto del titular con relaciones e historial. Prepara equivalencias,
     * previsión por mes y ventanas de siete y treinta días dentro de cada moneda.
     * El mismo conjunto activo aporta el detalle de cada categoría al diálogo.
     */
    public function forUser(User $user, CarbonImmutable $today, int $months, ?string $currency): array
    {
        $forecastStart = $today->startOfMonth();
        $forecastEnd = $forecastStart->addMonths($months)->subDay();
        $weekEnd = $today->addDays(6)->toDateString();
        $upcomingEnd = $today->addDays(29);
        $lastDate = $forecastEnd->max($upcomingEnd);
        $monthKeys = array_map(fn (int $offset) => $forecastStart->addMonths($offset)->format('Y-m'), range(0, $months - 1));
        $byDateAndId = static fn (array $a, array $b) =>
            [$a['date']->toDateString(), $a['item']->id] <=> [$b['date']->toDateString(), $b['item']->id];
        $all = Subscription::ownedBy($user)->with('expenseCategory', 'catalogService.category')->withRenewalHistory()
            ->whereIn('status', ['active','paused','cancelled'])
            ->when($currency !== null, fn ($query) => $query->where('currency', $currency))
            ->orderBy('id')->get();

        $groups = [];
        $upcoming = [];
        foreach ($all->groupBy('currency') as $currency => $items) {
            $active = $this->active($items, $today->toDateString());
            $yearly = BigRational::zero();
            $byCategory = [];
            $forecast = array_fill_keys($monthKeys, 0);
            $total30 = 0;
            $upcomingCount = 0;
            $weekTotal = 0;
            $week = [];
            $forecastNotes = [];
            $breakdown = array_fill_keys($monthKeys, []);
            foreach ($active->where('auto_renew', true) as $item) {
                $annual = $this->recurrence->annualEquivalent($item);
                $yearly = $yearly->plus($annual);
                $value = $annual->dividedBy(12);
                $category = $item->expenseCategory;
                $key = $category->id;
                $byCategory[$key] ??= [
                    'label' => $category->label(),
                    'slug' => $category->catalog_slug,
                    'scope' => $category->user_id === null ? 'global' : 'private',
                    'entries' => [],
                    'exact' => BigRational::zero(),
                ];
                // El desglose reutiliza los mismos importes y el mismo conjunto activo del titular.
                $byCategory[$key]['exact'] = $byCategory[$key]['exact']->plus($value);
                $byCategory[$key]['entries'][$item->id] = ['item' => $item, 'amount' => $value];
            }

            foreach ($items as $item) {
                if ($item->status !== 'active') {
                    continue;
                }
                $hasForecastRenewal = false;
                foreach ($this->recurrence->dates($item, $today, $lastDate) as $date) {
                    $month = $date->format('Y-m');
                    if (isset($forecast[$month])) {
                        $hasForecastRenewal = true;
                        $forecast[$month] += $item->amount_minor;
                        $breakdown[$month][] = compact('date', 'item');
                    }
                    if ($date->toDateString() <= $upcomingEnd->toDateString()) {
                        $total30 += $item->amount_minor;
                        $upcomingCount++;
                        $upcoming[] = ['date' => $date, 'item' => $item];
                    }
                    // Hoy cuenta como día uno. La lista y la tarjeta suman las mismas cuotas, sin redondearlas.
                    if ($date->toDateString() <= $weekEnd) {
                        $weekTotal += $item->amount_minor;
                        $week[] = ['date' => $date, 'item' => $item];
                    }
                }
                if (! $hasForecastRenewal && count($forecastNotes) < 8) {
                    $forecastNotes[] = [$item->name, $this->recurrence->missingReason($item, $today, $forecastEnd)];
                }
            }

            usort($week, $byDateAndId);
            foreach ($breakdown as &$events) {
                usort($events, $byDateAndId);
            }
            unset($events);

            // Reparte el total redondeado de la moneda entre categorías y luego entre filas.
            $categoryTotals = MoneyAmount::reconcileRoundedParts(array_map(fn (array $row) => $row['exact'], $byCategory));
            $categories = [];
            foreach ($byCategory as $id => $row) {
                $categories[$id] = $this->monthlyCategory($row, $categoryTotals[$id]);
            }

            $groups[$currency] = [
                'active' => $active->count(), 'active_sample' => $active->take(3),
                'month' => array_sum($categoryTotals),
                'year' => $yearly->toScale(0, RoundingMode::HalfUp)->toInt(),
                'paused' => $items->where('status', 'paused')->count(), 'upcoming_count' => $upcomingCount,
                'total7' => $weekTotal, 'week' => $week,
                'total30' => $total30, 'forecast' => $forecast, 'forecast_total' => array_sum($forecast),
                'breakdown' => $breakdown, 'forecast_notes' => $forecastNotes,
                'categories' => $categories,
            ];
        }

        usort($upcoming, $byDateAndId);

        return [
            'groups' => $groups,
            'upcoming' => array_slice($upcoming, 0, 30),
            'recent' => $all->sortByDesc('id')->take(8),
        ];
    }

    /**
     * Concilia las filas del diálogo dentro del titular, categoría y moneda que
     * ya delimitó la consulta. La previsión usa siempre las cuotas originales.
     */
    private function monthlyCategory(array $row, int $total): array
    {
        $amounts = MoneyAmount::reconcileRoundedParts(
            array_map(fn (array $entry) => $entry['amount'], $row['entries']), $total,
        );
        $entries = [];
        foreach ($row['entries'] as $id => $entry) {
            $entries[] = ['item' => $entry['item'], 'amount' => $amounts[$id]];
        }

        unset($row['exact']);

        return [...$row, 'entries' => $entries, 'amount' => $total];
    }

    private function active(Collection $items, string $today): Collection
    {
        return $items->filter(fn (Subscription $item) => $item->status === 'active'
            && $item->start_date->toDateString() <= $today
            && (! $item->end_date || $item->end_date->toDateString() > $today));
    }
}
