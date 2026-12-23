<?php

namespace App\Http\Controllers;

use App\Models\ExpenseCategory;
use App\Models\Subscription;
use App\Services\Recurrence;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CalendarController extends Controller
{
    private const TYPES = ['renewal','trial','expiry'];

    public function __invoke(Request $request, Recurrence $recurrence): View
    {
        $filter = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
            'day' => ['nullable', 'date_format:Y-m-d'],
            'type' => ['nullable', Rule::in(self::TYPES)],
            'category' => ['nullable', 'integer', 'min:1'],
            'service' => ['nullable', 'string', 'regex:/\A(?:(?:catalog|custom):)?[1-9][0-9]{0,17}\z/'],
            'mode' => ['nullable', Rule::in(['month', 'list', 'range'])],
        ]);
        $zone = $request->user()->timezone;
        $today = $recurrence->todayFor($zone);
        $month = isset($filter['month'])
            ? CarbonImmutable::parse($filter['month'].'-01', $zone)
            : $today->startOfMonth();
        $mode = $filter['mode'] ?? 'month';
        $start = $mode === 'range' ? $today : $month;
        $end = $mode === 'range' ? $today->addDays(29) : $month->endOfMonth()->startOfDay();
        $day = $mode !== 'range' && isset($filter['day']) ? CarbonImmutable::parse($filter['day'], $zone) : null;
        abort_if($day && $day->format('Y-m') !== $month->format('Y-m'), 422);
        $type = $filter['type'] ?? null;

        $owned = Subscription::ownedBy($request->user())->where('status','<>','archived');
        $selector = $filter['service'] ?? null;
        [$kind, $id] = $selector && str_contains($selector, ':') ? explode(':', $selector, 2) : ['legacy', $selector];
        $items = (clone $owned)->with('catalogService.category')->withRenewalHistory()
            ->when(isset($filter['category']), fn ($query) => $query->where('expense_category_id', $filter['category']))
            ->when($id, fn ($query) => match ($kind) {
                'catalog' => $query->where('catalog_service_id', $id),
                'custom' => $query->whereNull('catalog_service_id')->whereKey($id),
                default => $query->whereKey($id),
            })
            ->where('start_date', '<=', $end->toDateString())
            ->where(fn ($query) => $query->whereNull('end_date')->orWhere('end_date', '>=', $start->toDateString()))
            ->orderBy('id')->get();

        $events = [];
        foreach ($items as $item) {
            if (($type === null || $type === 'renewal') && $item->status === 'active') {
                foreach ($recurrence->dates($item, $start->max($today), $end) as $date) {
                    $events[$date->toDateString()][] = ['type'=>'renewal', 'item'=>$item];
                }
            }

            foreach (['trial'=>$item->trial_end_date,'expiry'=>$item->end_date] as $kind=>$date) {
                if (! $date || ($type !== null && $kind !== $type)) {
                    continue;
                }
                $key = $date->toDateString();
                if ($key >= $start->toDateString() && $key <= $end->toDateString()
                    && ($item->status === 'active' || ! $item->state_date || $key < $item->state_date->toDateString())) {
                    $events[$key][] = ['type'=>$kind, 'item'=>$item];
                }
            }
        }
        ksort($events);
        $totals = [];
        $renewalCount = 0;
        $countsByCurrency = [];
        foreach ($events as $rows) {
            foreach ($rows as $row) {
                if ($row['type'] === 'renewal') {
                    $currency = $row['item']->currency;
                    $renewalCount++;
                    $countsByCurrency[$currency] = ($countsByCurrency[$currency] ?? 0) + 1;
                    $totals[$currency] = ($totals[$currency] ?? 0) + $row['item']->amount_minor;
                }
            }
        }
        ksort($totals);
        $days = [];
        if ($mode === 'month') {
            for ($cell = $month->startOfWeek(CarbonImmutable::MONDAY); $cell->lte($end->endOfWeek(CarbonImmutable::SUNDAY)); $cell = $cell->addDay()) {
                $days[] = $cell->month === $month->month ? $cell : null;
            }
        }

        $services = (clone $owned)->with('catalogService')->orderBy('name')->orderBy('id')
            ->get(['id', 'name', 'catalog_service_id'])
            ->map(fn (Subscription $item) => $item->catalogService
                ? ['key' => 'catalog:'.$item->catalog_service_id, 'label' => $item->catalogService->name]
                : ['key' => 'custom:'.$item->id, 'label' => __('calendar.custom_service', ['name' => $item->name, 'id' => $item->id])])
            ->unique('key')->sortBy('label', SORT_NATURAL | SORT_FLAG_CASE);

        return view('calendar.index', [
            'month'=>$month, 'day'=>$day, 'days'=>$days, 'today'=>$today, 'mode'=>$mode, 'end'=>$end,
            'categories'=>ExpenseCategory::visibleTo($request->user())->orderBy('name')->get(),
            'services'=>$services, 'countsByCurrency'=>$countsByCurrency, 'renewalCount'=>$renewalCount,
            'eventFilters'=>array_filter(array_intersect_key($filter, array_flip(['type', 'category', 'service']))),
            'totals'=>$totals, 'events'=>$events, 'types'=>self::TYPES, 'type'=>$type,
            'displayEvents'=>$day ? array_intersect_key($events, [$day->toDateString()=>true]) : $events,
        ]);
    }
}
