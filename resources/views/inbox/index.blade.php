{{-- La bandeja y la campana reciben un mismo contador total de las entregas web del titular. --}}
@extends('layouts.app')

@section('title', __('v2.inbox'))
@section('section', __('v2.inbox'))

@section('content')
@php
    $owner = auth()->user();
    $today = \Carbon\CarbonImmutable::today($owner->timezone);
    $namedDay = fn ($day) => $day->isSameDay($today) ? __('inbox_nova.today')
        : ($day->isSameDay($today->subDay()) ? __('inbox_nova.yesterday') : $day->locale(app()->getLocale())->isoFormat(app()->getLocale() === 'es' ? 'D [de] MMMM' : 'D MMMM'));
@endphp
<div class="nova-inbox" data-inbox-focus="{{ session('inbox_focus') }}">
    <header class="pagehead page-head">
        <div><h1>{{ __('v2.inbox') }}</h1><p>{{ __('inbox_nova.intro') }}</p></div>
        <form method="POST" action="{{ route('inbox.read-all') }}">
            @csrf @method('PATCH')
            <x-inbox-filters :filter="$filter"/>
            <button type="submit" class="bt soft" id="ac-mark-all" @disabled(!$inboxUnread)>
                <x-ui-icon name="check-check" :size="19"/>{{ __('inbox_nova.mark_all') }}
            </button>
        </form>
    </header>
    <div class="ac-inbox">
        <section class="card ac-feed" aria-label="{{ __('v2.mailbox') }}">
            <div class="ac-filters">
                <nav class="z-seg" aria-label="{{ __('inbox_nova.read_status') }}">
                    @foreach (['all','unread','read'] as $status)
                        <a href="{{ route('inbox.index', ['status' => $status, 'type' => $filter['type']]) }}"
                            data-inbox-status="{{ $status }}" @if ($filter['status'] === $status) aria-current="true" @endif>
                            {{ __('inbox_nova.'.$status) }}@if ($status === 'unread') <span data-feed-count>{{ $inboxUnread }}</span>@endif
                        </a>
                    @endforeach
                </nav>
                <form action="{{ route('inbox.index') }}#ac-kind" method="GET">
                    <input type="hidden" name="status" value="{{ $filter['status'] }}">
                    <select id="ac-kind" name="type" aria-label="{{ __('inbox_nova.type') }}">
                        @foreach (['all','renew','summary','account'] as $type)
                            <option value="{{ $type }}" @selected($filter['type'] === $type)>{{ __('inbox_nova.type_'.$type) }}</option>
                        @endforeach
                    </select>
                    <noscript><button class="bt small" type="submit">{{ __('inbox_nova.apply') }}</button></noscript>
                </form>
            </div>
            @if ($undo)
                <div class="ac-undo">
                    <span role="status">{{ __($undo['bulk'] ? 'inbox_nova.all_changed' : 'inbox_nova.changed') }}</span>
                    <form method="POST" action="{{ route('inbox.undo') }}">
                        @csrf @method('PATCH')
                        <x-inbox-filters :filter="$filter"/>
                        <input type="hidden" name="receipt" value="{{ $undo['token'] }}">
                        <button type="submit" id="ac-undo"><x-ui-icon name="undo-2" :size="15"/>{{ __('inbox_nova.undo') }}</button>
                    </form>
                </div>
            @endif
            @php $previousDay = null; @endphp
            @forelse ($alerts as $alert)
                @php
                    $contract = $contracts->get($alert->subscription_id);
                    $date = \Carbon\CarbonImmutable::parse($alert->event_date, $owner->timezone)->locale(app()->getLocale());
                    $received = \Carbon\CarbonImmutable::parse($alert->received_at, config('app.timezone'))->setTimezone($owner->timezone);
                    $summary = in_array($alert->kind, ['weekly', 'monthly'], true);
                    // El tipo de cuenta resuelve un destino fijo. El formulario de lectura queda separado.
                    $accountEvent = \App\Enums\AccountAlertKind::identify($alert->kind, $alert->label);
                    $destination = match (true) {
                        $accountEvent !== null => route($accountEvent->routeName()),
                        $contract !== null => route('subscriptions.show', $contract),
                        $summary => route('analytics'),
                        default => null,
                    };
                    $label = $alert->label ?? $contract?->name ?? __('alerts.kind_'.$alert->kind);
                    $title = match($alert->kind) {
                        'renewal' => __($date->isSameDay($today->addDay()) ? 'inbox_nova.renew_tomorrow' : 'inbox_nova.renew_on', [
                            'name' => $label, 'date' => rtrim($date->isoFormat('D MMM'), '.'),
                        ]),
                        'trial', 'expiry' => $label.' · '.__('alerts.kind_'.$alert->kind),
                        'weekly', 'monthly' => __('inbox_nova.'.$alert->kind),
                        default => $alert->label ?? $accountEvent?->title() ?? __('inbox_nova.type_account'),
                    };
                    $text = $contract
                        ? \App\Support\MoneyAmount::display($contract->amount_minor, $contract->currency).' · '.($contract->plan ?: __('inbox_nova.personal_plan'))
                        : ($summary ? __('inbox_nova.summary_text') : $date->isoFormat('ll'));
                    $read = $alert->read_at !== null;
                    $action = __($read ? 'alerts.mark_unread' : 'alerts.mark_read');
                @endphp
                @if ($previousDay !== $received->toDateString())
                    <h2 class="ac-date">{{ $namedDay($received) }}</h2>
                    @php $previousDay = $received->toDateString(); @endphp
                @endif
                <article @class(['ac-message', 'ac-unread' => !$read]) id="message-{{ $alert->delivery_id }}"
                    data-delivery-id="{{ $alert->delivery_id }}" data-read="{{ (int) $read }}">
                    @if ($destination)<a class="ac-link" href="{{ $destination }}">@else<div class="ac-link">@endif
                        @if ($contract)
                            <x-catalog-mark :service="$contract->catalogService" :name="$contract->name" :size="42"/>
                        @else
                            <span @class(['ac-chip', 'ac-summary' => $summary])><x-ui-icon :name="$summary ? 'chart-column' : 'bell'" :size="20"/></span>
                        @endif
                        <span class="ac-copy"><b>{{ $title }}</b><span>{{ $text }}</span></span>
                        <time datetime="{{ $received->toIso8601String() }}">{{ $received->format('H:i') }}</time>
                    @if ($destination)</a>@else</div>@endif
                    <form method="POST" action="{{ route('inbox.update', $alert->delivery_id) }}">
                        @csrf @method('PATCH')
                        <x-inbox-filters :filter="$filter"/>
                        <button type="submit" class="z-button ghost" data-ac-message="{{ $alert->delivery_id }}"
                            name="read" value="{{ (int) !$read }}" title="{{ $action }}" aria-label="{{ $action }} · {{ $title }}">
                            <x-ui-icon :name="$read ? 'mail' : 'mail-open'" :size="17"/>
                        </button>
                    </form>
                </article>
            @empty
                <div class="ac-empty"><x-ui-icon name="inbox" :size="34"/>
                    <h2>{{ __('inbox_nova.empty_view') }}</h2>
                    <a class="bt soft" href="{{ route('inbox.index') }}">{{ __('inbox_nova.view_all') }}</a>
                </div>
            @endforelse
            {{ $alerts->links() }}
        </section>

        <aside class="ac-stack">
            <x-alert-column :prefs="$prefs" :telegram-linked="$telegramLinked" :filter="$filter"/>
            <section class="card ac-panel ac-preview">
                <div class="ac-header"><h2>{{ __('inbox_nova.next') }}</h2><x-ui-icon name="clock-3" :size="18"/></div>
                @if ($next && ($contract = $contracts->get($next->subscription_id)))
                    @php $scheduled = \Carbon\CarbonImmutable::parse($next->scheduled_for, $owner->timezone); @endphp
                    <a class="ac-next" href="{{ route('subscriptions.show', $contract) }}">
                        <x-catalog-mark :service="$contract->catalogService" :name="$contract->name" :size="40"/>
                        <span><b>{{ $contract->name }}</b><small>{{ \Carbon\CarbonImmutable::parse($next->event_date, $owner->timezone)->locale(app()->getLocale())->isoFormat('D MMM') }} · {{ \App\Support\MoneyAmount::display($contract->amount_minor, $contract->currency) }}</small></span>
                        <x-ui-icon name="arrow-up-right" :size="16"/>
                    </a>
                    <div class="ac-when"><x-ui-icon name="calendar-clock" :size="17"/>{{ __('inbox_nova.reminder') }} · {{ $namedDay($scheduled) }}</div>
                @else
                    <p class="muted">{{ __('inbox_nova.no_next') }}</p>
                @endif
            </section>
        </aside>
    </div>
</div>
@endsection
