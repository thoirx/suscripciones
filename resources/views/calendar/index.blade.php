@extends('layouts.app')

@section('title', __('ui.calendar'))
@section('section', __('ui.calendar'))

@section('content')
    @php
        // Los enlaces reconstruyen el estado desde los filtros validados en el servidor.
        $base = [...$eventFilters, 'mode' => $mode, 'month' => $month->format('Y-m')];
        $link = fn (array $changes = []) => route('calendar', array_replace($base, $changes));
        $activeFilters = array_filter(array_intersect_key($eventFilters, array_flip(['type', 'category', 'service'])));
        $monthLabel = \Illuminate\Support\Str::ucfirst($month->locale(app()->getLocale())->isoFormat('MMMM YYYY'));
        $formatDate = fn ($date) => $date->locale(app()->getLocale())->isoFormat('LL');
        $agenda = $day ? $formatDate($day) : __('calendar.agenda');
    @endphp
    <div class="nova-calendar">
        <header class="pagehead page-head h-head">
            <div><h1>{{ __('ui.calendar') }}</h1><p>{{ __('calendar.intro') }}</p></div>
            <div class="actions">
                <select id="h-currency" data-route-select aria-label="{{ __('account.currency') }}">
                    <option value="{{ $link(['currency' => null, 'day' => $day?->toDateString()]) }}">{{ __('subscriptions.all') }}</option>
                    @foreach ($currencies as $option)
                        <option value="{{ $link(['currency' => $option, 'day' => $day?->toDateString()]) }}" @selected($currency === $option)>{{ $option }}</option>
                    @endforeach
                </select>
                <a class="bt primary" data-new-subscription href="{{ route('subscriptions.create') }}"><x-ui-icon name="plus" :size="18"/>{{ __('subscriptions.create') }}</a>
            </div>
        </header>

        <section class="card h-calendar" aria-labelledby="calendar-window">
            <div class="between h-cal-top">
                <div class="row">
                    @if ($mode === 'range')
                        <h2 id="calendar-window">
                            <time datetime="{{ $today->toDateString() }}" aria-label="{{ $formatDate($today) }}">{{ $today->locale(app()->getLocale())->isoFormat('D MMM') }}</time>
                            –
                            <time datetime="{{ $end->toDateString() }}" aria-label="{{ $formatDate($end) }}">{{ $end->locale(app()->getLocale())->isoFormat('D MMM') }}</time>
                        </h2>
                    @else
                        <a class="icon-btn ghost small" rel="prev" href="{{ $link(['month' => $month->subMonth()->format('Y-m')]) }}"
                           aria-label="{{ __('calendar.previous') }}"><x-ui-icon name="chevron-left" :size="17"/></a>
                        <h2 id="calendar-window">{{ $monthLabel }}</h2>
                        <a class="icon-btn ghost small" rel="next" href="{{ $link(['month' => $month->addMonth()->format('Y-m')]) }}"
                           aria-label="{{ __('calendar.next') }}"><x-ui-icon name="chevron-right" :size="17"/></a>
                        <a class="bt small" data-calendar-today href="{{ $link(['month' => $today->format('Y-m')]) }}">{{ __('calendar.today') }}</a>
                    @endif
                </div>
                <div class="row">
                    <select id="h-service" data-route-select aria-label="{{ __('calendar.service') }}">
                        <option value="{{ $link(['service' => null, 'category' => null, 'type' => null]) }}">{{ __('fintech.all_services') }}</option>
                        @if ($activeFilters)
                            <option selected value="{{ $link() }}">{{ implode(' · ', array_filter([
                                $services->firstWhere('key', $activeFilters['service'] ?? '')['label'] ?? null,
                                $categories->find($activeFilters['category'] ?? 0)?->label(),
                                $type ? __('calendar.'.$type) : null,
                            ])) ?: __('calendar.active_filters') }}</option>
                        @endif
                        <optgroup label="{{ __('calendar.service') }}">
                            @if (isset($activeFilters['service']))
                                <option value="{{ $link(['service' => null]) }}">{{ __('fintech.all_services') }}</option>
                            @endif
                            @foreach ($services as $service)
                                <option value="{{ $link(['service' => $service['key']]) }}">{{ $service['label'] }}</option>
                            @endforeach
                        </optgroup>
                        <optgroup label="{{ __('catalog.category') }}">
                            @if (isset($activeFilters['category']))
                                <option value="{{ $link(['category' => null]) }}">{{ __('fintech.all_categories') }}</option>
                            @endif
                            @foreach ($categories as $category)
                                <option value="{{ $link(['category' => $category->id]) }}">{{ $category->label() }}</option>
                            @endforeach
                        </optgroup>
                        <optgroup label="{{ __('calendar.type') }}">
                            @if ($type)
                                <option value="{{ $link(['type' => null]) }}">{{ __('subscriptions.all') }}</option>
                            @endif
                            @foreach ($types as $kind)
                                <option value="{{ $link(['type' => $kind]) }}">{{ __('calendar.'.$kind) }}</option>
                            @endforeach
                        </optgroup>
                    </select>
                    <nav class="z-seg" aria-label="{{ __('calendar.views') }}">
                        @foreach (['month' => 'calendar-days', 'list' => 'list', 'range' => null] as $choice => $icon)
                            <a data-calendar-view="{{ $choice }}" href="{{ $link(['mode' => $choice]) }}" @if ($mode === $choice) aria-current="true" @endif>
                                @if ($icon)<x-ui-icon :name="$icon" :size="15"/>@endif{{ __('fintech.'.$choice) }}
                            </a>
                        @endforeach
                    </nav>
                </div>
            </div>

            <div class="h-cal-stats row">
                <span><x-ui-icon name="calendar-check" :size="17"/> <b data-renewal-count>{{ $renewalCount }}</b> {{ __('fintech.renewals') }}</span>
                @foreach ($totals ?: ($currency ? [$currency => 0] : []) as $unit => $amount)
                    <span data-calendar-currency="{{ $unit }}" data-minor-value="{{ $amount }}"
                          aria-label="{{ trans_choice('calendar.charges', $countsByCurrency[$unit] ?? 0) }} · {{ $unit }}">
                        <x-ui-icon name="wallet" :size="17"/> <b>{{ \App\Support\MoneyAmount::display($amount, $unit) }}</b> {{ __('fintech.expected') }}
                    </span>
                @endforeach
                @if ($pastCount)
                    <label class="h-hist-toggle">
                        <input type="checkbox" id="h-history" data-route-select
                               value="{{ $link(['history' => (int) !$showHistory, 'day' => $day?->toDateString()]) }}" @checked($showHistory)>
                        {{ __('calendar.show_past', ['count' => $pastCount]) }}
                    </label>
                @endif
            </div>

            @if ($mode === 'month')
                <div class="h-days">
                    @foreach (__('calendar.weekdays') as $weekday)<div>{{ $weekday }}</div>@endforeach
                    @foreach ($days as $cell)
                        @php
                            $key = $cell->toDateString();
                            $outside = ! $cell->isSameMonth($month);
                            $rows = $events[$key] ?? [];
                            $id = 'calendar-day-'.$key;
                        @endphp
                        @if ($outside)
                            <a class="h-day h-day-muted" href="{{ $link(['month' => $cell->format('Y-m')]) }}"
                               aria-label="{{ __('calendar.day_label', ['date' => $formatDate($cell), 'count' => 0]) }}">
                                <span>{{ $cell->day }}</span>
                            </a>
                        @else
                            <a @class(['h-day', 'h-day-today' => $today->isSameDay($cell)]) data-day="{{ $key }}"
                               href="{{ $link(['day' => $key]) }}#agenda" data-dialog="{{ $id }}" aria-controls="{{ $id }}" aria-haspopup="dialog"
                               @if ($today->isSameDay($cell)) aria-current="date" @endif
                               aria-label="{{ __('calendar.day_label', ['date' => $formatDate($cell), 'count' => count($rows)]) }}">
                                <span>{{ $cell->day }}</span>
                                @foreach (array_slice($rows, 0, 2) as $row)
                                    <span @class(['h-event', 'h-history' => $row['type'] === 'estimate', 'h-paid' => $row['type'] === 'payment'])>
                                        <x-catalog-mark :service="$row['item']->catalogService" :name="$row['item']->name" :size="19" aria-hidden="true"/>
                                        <span>{{ $row['item']->name }}</span>
                                        <b>{{ $row['amount'] !== null && $row['currency'] ? \App\Support\MoneyAmount::display($row['amount'], $row['currency']) : '—' }}</b>
                                    </span>
                                @endforeach
                                @if (count($rows) > 2)<small>+{{ count($rows) - 2 }}</small>@endif
                            </a>
                        @endif
                    @endforeach
                </div>
            @endif

            <div @class(['h-agenda-under' => $mode === 'month' && ! $day]) id="agenda">
                @if ($mode === 'month' || $day)
                    <h3>{{ $agenda }}</h3>
                    @if ($day)<a class="bt small calendar-all-days" href="{{ $link() }}">{{ __('calendar.all_days') }}</a>@endif
                @endif
                <div class="h-agenda">
                    @forelse ($displayEvents as $key => $rows)
                        @php
                            $date = \Carbon\CarbonImmutable::parse($key, $today->timezone)->locale(app()->getLocale());
                        @endphp
                        @foreach ($rows as $row)
                            @include('calendar.event', ['event' => $row, 'date' => $date, 'dialog' => false])
                        @endforeach
                    @empty
                        <x-empty-state :title="__('calendar.empty')"/>
                    @endforelse
                </div>
            </div>
            @if ($pastCount && $showHistory)
                <p class="h-cal-note">{{ __('calendar.'.(collect($events)->flatten(1)->contains('type', 'payment') ? 'past_note_with_payment' : 'past_note')) }}</p>
            @endif
        </section>

        @foreach ($days as $cell)
            @if ($cell->isSameMonth($month))
                @php
                    $key = $cell->toDateString();
                    $rows = $events[$key] ?? [];
                    $byCurrency = collect($rows)->where('type', 'renewal')->groupBy('currency');
                @endphp
                <x-nova-dialog :id="'calendar-day-'.$key" :title="$formatDate($cell)" class="calendar-day-dialog">
                    <div class="h-break between">
                        <span>{{ trans_choice('calendar.event_count', count($rows)) }}</span>
                        @foreach ($byCurrency as $unit => $charges)
                            <strong>{{ \App\Support\MoneyAmount::display($charges->sum('amount'), $unit) }} · {{ __('fintech.expected') }}</strong>
                        @endforeach
                    </div>
                    @forelse ($rows as $row)
                        @include('calendar.event', ['event' => $row, 'date' => $cell->locale(app()->getLocale()), 'dialog' => true])
                    @empty
                        <x-empty-state :title="__('calendar.empty')"/>
                    @endforelse
                </x-nova-dialog>
            @endif
        @endforeach
    </div>
@endsection
