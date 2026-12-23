<?php

namespace App\Services;

use App\Models\Subscription;
use App\Models\User;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

class SubscriptionOverview
{
    public function __construct(private Recurrence $recurrence) {}

    public function forUser(User $user, CarbonImmutable $today, int $months, ?string $currency): array
    {
        $forecastEnd = $today->startOfMonth()->addMonths($months)->subDay();
        $upcomingEnd = $today->addDays(29);
        $lastDate = $forecastEnd->max($upcomingEnd);
        $monthKeys = array_map(fn (int $offset) => $today->startOfMonth()->addMonths($offset)->format('Y-m'), range(0, $months - 1));
        $all = Subscription::ownedBy($user)->with('expenseCategory', 'catalogService.category')->withRenewalHistory()
            ->whereIn('status', ['active','paused','cancelled'])
            ->when($currency !== null, fn ($query) => $query->where('currency', $currency))
            ->orderBy('id')->get();

        $groups = [];
        $upcoming = [];
        foreach ($all->groupBy('currency') as $currency => $items) {
            $active = $this->active($items, $today->toDateString());
            $monthly = BigRational::zero();
            $yearly = BigRational::zero();
            $byCategory = [];
            $forecast = array_fill_keys($monthKeys, 0);
            $total30 = 0;
            $upcomingCount = 0;
            $forecastNotes = [];
            $breakdown = array_fill_keys($monthKeys, []);
            foreach ($active->where('auto_renew', true) as $item) {
                $annual = $this->recurrence->annualEquivalent($item);
                $yearly = $yearly->plus($annual);
                $value = $annual->dividedBy(12);
                $monthly = $monthly->plus($value);
                $category = $item->expenseCategory;
                $key = $category->id;
                $byCategory[$key] ??= [
                    'label' => $category->label(),
                    'slug' => $category->catalog_slug,
                    'scope' => $category->user_id === null ? 'global' : 'private',
                    'amount' => BigRational::zero(),
                ];
                $byCategory[$key]['amount'] = $byCategory[$key]['amount']->plus($value);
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
                }
                if (! $hasForecastRenewal && count($forecastNotes) < 8) {
                    $forecastNotes[] = [$item->name, $this->recurrence->missingReason($item, $today, $forecastEnd)];
                }
            }

            $round = fn (BigRational $value): int => $value->toScale(0, RoundingMode::HalfUp)->toInt();
            $groups[$currency] = [
                'active' => $active->count(), 'month' => $round($monthly), 'year' => $round($yearly),
                'paused' => $items->where('status', 'paused')->count(), 'upcoming_count' => $upcomingCount,
                'total30' => $total30, 'forecast' => $forecast, 'breakdown' => $breakdown, 'forecast_notes' => $forecastNotes, 'categories' => array_map(fn (array $row) => [...$row, 'amount' => $round($row['amount'])], $byCategory),
            ];
        }

        usort($upcoming, fn (array $a, array $b) => [$a['date']->toDateString(), $a['item']->id] <=> [$b['date']->toDateString(), $b['item']->id]);

        return [
            'groups' => $groups,
            'upcoming' => array_slice($upcoming, 0, 30),
            'recent' => $all->sortByDesc('id')->take(8),
        ];
    }

    private function active(Collection $items, string $today): Collection
    {
        return $items->filter(fn (Subscription $item) => $item->status === 'active'
            && $item->start_date->toDateString() <= $today
            && (! $item->end_date || $item->end_date->toDateString() > $today));
    }
}
