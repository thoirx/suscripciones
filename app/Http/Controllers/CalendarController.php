<?php

namespace App\Http\Controllers;

use App\Models\ExpenseCategory;
use App\Models\Subscription;
use App\Services\Recurrence;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Prepara el calendario del titular a partir de una sola ventana de fechas civiles. */
class CalendarController extends Controller
{
    private const TYPES = ['renewal', 'trial', 'expiry'];

    public function __invoke(Request $request, Recurrence $recurrence): View
    {
        $filter = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
            'day' => ['nullable', 'date_format:Y-m-d'],
            'type' => ['nullable', Rule::in(self::TYPES)],
            'category' => ['nullable', 'integer', 'min:1'],
            'service' => ['nullable', 'string', 'regex:/\A(?:(?:catalog|custom):)?[1-9][0-9]{0,17}\z/'],
            'mode' => ['nullable', Rule::in(['month', 'list', 'range'])],
            'currency' => ['nullable', Rule::in(ProfileController::CURRENCIES)],
            'history' => ['nullable', 'boolean'],
        ]);

        $owner = $request->user();
        $today = $recurrence->todayFor($owner->timezone);
        $month = isset($filter['month'])
            ? CarbonImmutable::parse($filter['month'].'-01', $owner->timezone)
            : $today->startOfMonth();
        $mode = $filter['mode'] ?? 'month';
        $start = $mode === 'range' ? $today : $month;
        // Son 30 fechas, incluida la de hoy. Sumar horas cambiaría los límites al cambiar el reloj.
        $end = $mode === 'range' ? $today->addDays(29) : $month->endOfMonth()->startOfDay();
        $day = $mode !== 'range' && isset($filter['day']) ? CarbonImmutable::parse($filter['day'], $owner->timezone) : null;
        abort_if($day && $day->format('Y-m') !== $month->format('Y-m'), 422);
        $type = $filter['type'] ?? null;
        $currency = $filter['currency'] ?? null;
        $showHistory = ! isset($filter['history']) || (bool) $filter['history'];

        // El selector solo restringe este ámbito. Los identificadores privados de otro titular quedan fuera.
        $owned = Subscription::ownedBy($owner)->unarchived();
        $selector = $filter['service'] ?? null;
        [$kind, $id] = $selector && str_contains($selector, ':') ? explode(':', $selector, 2) : ['legacy', $selector];
        $items = (clone $owned)->with('catalogService.category')->withRenewalHistory()
            ->when(isset($filter['category']), fn ($query) => $query->where('expense_category_id', $filter['category']))
            ->when($id, fn ($query) => match ($kind) {
                'catalog' => $query->where('catalog_service_id', $id),
                'custom' => $query->whereNull('catalog_service_id')->whereKey($id),
                default => $query->whereKey($id),
            })
            ->orderBy('id')->get();

        $events = [];
        $pastCount = $renewalCount = 0;
        $totals = $countsByCurrency = [];
        $todayKey = $today->toDateString();
        foreach ($items as $item) {
            foreach ($this->itemEvents($item, $recurrence, $start, $end, $today, $type) as $row) {
                if ($currency && $row['currency'] !== $currency) {
                    continue;
                }
                $isPast = $row['date'] < $todayKey;
                $pastCount += (int) $isPast;
                if ($isPast && ! $showHistory) {
                    continue;
                }
                $events[$row['date']][] = $row;
                if ($row['type'] === 'renewal') {
                    $unit = $row['currency'];
                    $renewalCount++;
                    $countsByCurrency[$unit] = ($countsByCurrency[$unit] ?? 0) + 1;
                    $totals[$unit] = ($totals[$unit] ?? 0) + $row['amount'];
                }
            }
        }
        ksort($events);
        ksort($totals);

        $days = [];
        if ($mode === 'month') {
            for ($cell = $month->startOfWeek(CarbonImmutable::MONDAY); $cell->lte($end->endOfWeek(CarbonImmutable::SUNDAY)); $cell = $cell->addDay()) {
                $days[] = $cell;
            }
        }

        $services = (clone $owned)->with('catalogService')->orderBy('name')->orderBy('id')
            ->get(['id', 'name', 'catalog_service_id'])
            ->map(fn (Subscription $item) => $item->catalogService
                ? ['key' => 'catalog:'.$item->catalog_service_id, 'label' => $item->catalogService->name]
                : ['key' => 'custom:'.$item->id, 'label' => __('calendar.custom_service', ['name' => $item->name, 'id' => $item->id])])
            ->unique('key')->sortBy('label', SORT_NATURAL | SORT_FLAG_CASE);

        return view('calendar.index', [
            'month' => $month, 'day' => $day, 'days' => $days, 'today' => $today, 'mode' => $mode, 'end' => $end,
            'categories' => ExpenseCategory::visibleTo($owner)->orderBy('name')->get(),
            'services' => $services, 'countsByCurrency' => $countsByCurrency, 'renewalCount' => $renewalCount,
            'eventFilters' => array_intersect_key($filter, array_flip(['type', 'category', 'service', 'currency', 'history'])),
            'currencies' => ProfileController::CURRENCIES, 'currency' => $currency,
            'totals' => $totals, 'events' => $events, 'types' => self::TYPES, 'type' => $type,
            'showHistory' => $showHistory, 'pastCount' => $pastCount,
            'displayEvents' => $day ? array_intersect_key($events, [$day->toDateString() => true]) : $events,
        ]);
    }

    /** Cada fila lleva su propio importe y naturaleza, incluso si se editó la cuota después de pagarla. */
    private function itemEvents(Subscription $item, Recurrence $recurrence, CarbonImmutable $start,
        CarbonImmutable $end, CarbonImmutable $today, ?string $type): iterable
    {
        $from = $start->toDateString();
        $until = $end->toDateString();
        $todayKey = $today->toDateString();
        if ($type === null || $type === 'renewal') {
            foreach ($recurrence->dates($item, $start->max(CarbonImmutable::parse($item->start_date->toDateString(), $start->timezone)), $end) as $date) {
                $key = $date->toDateString();
                if ($key < $todayKey || $item->status === 'active') {
                    yield $this->row($item, $key, $key < $todayKey ? 'estimate' : 'renewal');
                }
            }
        }

        if ($type === null) {
            $paid = $item->renewalSchedule()['paid_anchor'];
            if ($paid && $paid >= $from && $paid <= min($todayKey, $until)) {
                $created = json_decode($item->created_history ?? '{}', true);
                // Las cuotas antiguas pueden acreditar la fecha sin guardar el importe original.
                yield [
                    'date' => $paid, 'type' => 'payment', 'item' => $item,
                    'currency' => $created['currency'] ?? null, 'amount' => $created['amount_minor'] ?? null,
                ];
            }
        }

        foreach (['trial' => $item->trial_end_date, 'expiry' => $item->end_date] as $kind => $date) {
            if (! $date || ($type !== null && $kind !== $type)) {
                continue;
            }
            $key = $date->toDateString();
            if ($key >= $from && $key <= $until
                && ($item->status === 'active' || ! $item->state_date || $key < $item->state_date->toDateString())) {
                yield $this->row($item, $key, $kind);
            }
        }
    }

    private function row(Subscription $item, string $date, string $type): array
    {
        return ['date' => $date, 'type' => $type, 'item' => $item, 'currency' => $item->currency, 'amount' => $item->amount_minor];
    }
}
