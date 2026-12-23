@extends('layouts.app')
@section('title', __('v2.inbox'))
@section('content')
    <header class="pagehead">
        <div><h1>{{ __('v2.inbox') }}</h1><p>{{ __('v2.reminders') }}</p></div>
        <div class="actions">

            @if($unread)
                <form method="POST" action="{{ route('inbox.read-all') }}">@csrf @method('PATCH')
                    <button class="bt soft"><x-ui-icon name="check-check" :size="17"/>{{ __('alerts.read_all') }}</button>
                </form>
            @endif
        </div>
    </header>
    <div class="split"><section class="card messages">
        <header class="cardhead"><h2>{{ __('v2.mailbox') }}</h2>
        <nav class="seg" aria-label="{{ __('v2.inbox') }}">
            <a @class(['bt','on' => empty($filter['unread'])]) href="{{ route('inbox.index') }}">{{ __('subscriptions.all') }}</a>
            <a @class(['bt','on' => !empty($filter['unread'])]) href="{{ route('inbox.index',['unread'=>1]) }}">{{ __('alerts.unread') }}</a>
        </nav></header>
        @forelse($alerts as $alert)
            <article @class(['message','read'=>$alert->read_at!==null]) data-delivery-id="{{ $alert->delivery_id }}">
                @if($contract = $contracts->get($alert->subscription_id))
                    <x-catalog-mark :service="$contract->catalogService" :name="$contract->name" :size="41" />
                @endif
                <div class="min-w-0" style="flex: 1; overflow-wrap: anywhere">
                    @if($contract)<a href="{{ route('subscriptions.show',$contract) }}">@endif
                    @php($eventDate = \Carbon\CarbonImmutable::parse($alert->event_date,auth()->user()->timezone)->locale(app()->getLocale()))
                    @php($remaining = (int) now(auth()->user()->timezone)->startOfDay()->diffInDays($eventDate))
                    <b>{{ $alert->label ?? __('alerts.kind_'.$alert->kind) }}@if($remaining>=0 && $alert->kind==='renewal') · {{ trans_choice('dashboard.countdown',$remaining) }}@endif</b>
                    <p>{{ $alert->kind==='renewal' ? __('fintech.forecast_charge',['date'=>$eventDate->isoFormat('ll')]) : __('alerts.kind_'.$alert->kind).' · '.$eventDate->isoFormat('ll') }}
                        @if($contract) · {{ \App\Support\MoneyAmount::display($contract->amount_minor,$contract->currency) }} @endif</p>
                    @if($contract)</a>@endif
                </div>
                <form method="POST" action="{{ route('inbox.update',$alert->delivery_id) }}">@csrf @method('PATCH')
                    <button class="bt ib" name="read" value="{{ $alert->read_at === null ? 1 : 0 }}" aria-label="{{ __('alerts.'.($alert->read_at === null ? 'mark_read' : 'mark_unread')) }}"><x-ui-icon :name="$alert->read_at ? 'mail' : 'check'"/></button>
                </form>
            </article>
        @empty
            <x-empty-state :title="__('alerts.empty')" />
        @endforelse
        {{ $alerts->links() }}
    </section><x-alert-column/></div>
@endsection
