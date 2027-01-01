@extends('layouts.app')

@section('title', $item->name)
@section('section', __('ui.subscriptions'))

@section('content')
    @php
        // Los botones reflejan la máquina de estados. El controlador vuelve a comprobar cada transición.
        $options = [];
        if ($item->status === 'active') $options['pause'] = ['pause', 'subscriptions.pause', 'nova-lifecycle.pause_confirm'];
        if ($item->status === 'paused' && $canResume) $options['resume'] = ['play', 'subscriptions.resume', 'nova-lifecycle.resume_confirm'];
        if (in_array($item->status,['active','paused'],true)) $options['cancel'] = ['ban', 'subscriptions.cancel', 'subscriptions.cancel_confirm'];
        if ($item->status === 'archived') $options['restore'] = ['archive-restore', 'fintech.restore', 'nova-lifecycle.restore_confirm'];
        else $options['archive'] = ['archive', 'subscriptions.archive', 'nova-lifecycle.archive_confirm'];
        $options['delete'] = ['trash-2', 'subscriptions.delete', 'subscriptions.delete_confirm'];
        $primary = array_key_first($options);
        if (!in_array($primary,['pause','resume'],true)) $primary = null;
        $shortDate = fn ($date) => $date?->locale(app()->getLocale())->isoFormat('D MMM YYYY') ?? '—';
    @endphp
    <div class="sub-root" data-sub-page="detalle">
        <a class="sub-back" href="{{ route('subscriptions.index') }}"><x-ui-icon name="arrow-left" :size="17" />{{ __('fintech.mine') }}</a>
        <header class="pagehead page-head sub-title">
            <div class="row">
                <x-catalog-mark :service="$item->catalogService" :name="$item->name" :size="62"/>
                <div><h1>{{ $item->name }}</h1><div class="sub-plan">
                    <span class="sub-status sub-{{ $item->status }}" data-subscription-status="{{ $item->status }}">{{ __('subscriptions.'.$item->status) }}</span>
                    @if ($item->plan)<span>{{ $item->plan }}</span>@endif
                </div></div>
            </div>
            <div class="row sub-cta">
                @if ($primary)
                    <button class="btn" type="button" aria-haspopup="dialog" data-dialog="sub-{{ $primary }}"><x-ui-icon :name="$options[$primary][0]" :size="16" />{{ __($options[$primary][1]) }}</button>
                @endif
                <a class="btn primary" href="{{ route('subscriptions.edit',$item) }}"><x-ui-icon name="pencil" :size="16" />{{ __('fintech.edit') }}</a>
                <button class="icon-btn sub-icon" type="button" aria-haspopup="dialog" data-dialog="sub-more" aria-label="{{ __('nova-lifecycle.more') }}"><x-ui-icon name="ellipsis" :size="17" /></button>
            </div>
        </header>
        <div class="sub-split sub-detail">
            <section class="card sub-data">
                <div class="sub-metrics">
                    <div><span>{{ __('nova-lifecycle.per_cycle') }}</span><strong>{{ $summary['price'] }}</strong></div>
                    <div><span>{{ __('nova-list.monthly_cost') }}</span><strong>{{ $summary['monthly'] }}</strong></div>
                    <div><span>{{ __('nova-list.yearly_cost') }}</span><strong>{{ $summary['annual'] }}</strong></div>
                </div>
                <div class="sub-info">
                    <h2>{{ __('nova-lifecycle.plan_details') }}</h2>
                    <dl class="sub-details">
                        <div><dt>{{ __('catalog.category') }}</dt><dd><span class="sub-cat" style="--sub-category:{{ config('fintech.categories.'.$item->expenseCategory->catalog_slug,'#77ced0') }}">{{ $item->expenseCategory->label() }}</span></dd></div>
                        <div><dt>{{ __('nova-lifecycle.cycle') }}</dt><dd><x-frequency :item="$item" /></dd></div>
                        <div><dt>{{ __('subscriptions.start_date') }}</dt><dd>{{ $shortDate($item->start_date) }}</dd></div>
                        <div><dt>{{ __('account.currency') }}</dt><dd>{{ $item->currency }}</dd></div>
                        <div><dt>{{ __('subscriptions.auto_renew') }}</dt><dd>{{ __($item->auto_renew ? 'fintech.yes' : 'fintech.no') }}</dd></div>
                        <div><dt>{{ __('subscriptions.next') }}</dt><dd>
                            @if ($nextRenewal)<time datetime="{{ $nextRenewal->toDateString() }}">{{ $shortDate($nextRenewal) }}</time>
                            @else<span aria-label="{{ __('subscriptions.'.$renewalReason) }}">—</span>@endif
                        </dd></div>
                    </dl>
                    @if ($item->notes)<div class="sub-notes"><b>{{ __('subscriptions.notes') }}</b><p>{{ $item->notes }}</p></div>@endif
                    @if ($item->url)
                        <a class="sub-provider" href="{{ $item->url }}" target="_blank" rel="noopener noreferrer">{{ __('nova-lifecycle.website') }}<x-ui-icon name="external-link" :size="15" /><span class="sub-sr"> {{ $item->url }}</span></a>
                    @endif
                </div>
            </section>
            <aside class="card sub-calendar">
                <div class="row between sub-timeline-head"><h2>{{ __('fintech.next_charges') }}</h2><x-ui-icon name="calendar-clock" :size="20" /></div>
                @if ($charges)
                    <ol class="sub-timeline">
                        @foreach ($charges as $date)
                            <li><div><time datetime="{{ $date->toDateString() }}">{{ $date->locale(app()->getLocale())->isoFormat('LL') }}</time>
                                <small>{{ $loop->first ? trans_choice('dashboard.countdown', (int) \Carbon\CarbonImmutable::parse($today->toDateString(),$date->timezone)->diffInDays($date)) : __('nova-lifecycle.renewal_planned') }}</small></div>
                                <b>{{ $summary['price'] }}</b></li>
                        @endforeach
                    </ol>
                    @include('subscriptions.forecast', ['forecast'=>$summary['forecast']])
                @else
                    <div class="sub-timeline-empty"><x-ui-icon name="calendar-off" :size="24" />
                        {{ __('subscriptions.'.($item->status === 'paused' && !$canResume ? 'resume_unavailable' : $renewalReason)) }}
                    </div>
                @endif
            </aside>
        </div>
        @include('subscriptions.lifecycle-dialogs')
    </div>
@endsection
