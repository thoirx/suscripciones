@extends('layouts.app')

@section('title', $item->name)
@section('section', __('ui.subscriptions'))

@section('content')
    <a class="back" href="{{ route('subscriptions.index') }}"><x-ui-icon name="arrow-left" :size="17"/>{{ __('fintech.mine') }}</a>
    <section class="card pad showtitle">
        <div class="flex">
            <x-catalog-mark :service="$item->catalogService" :name="$item->name" :size="68"/>
            <div><h1>{{ $item->name }}</h1><p>{{ $item->plan ?: $item->expenseCategory->label() }}</p></div>
            <span @class(['chip',$item->status])>{{ __('subscriptions.'.$item->status) }}</span>
        </div>
        <div class="actions">
            <a class="bt primary" href="{{ route('subscriptions.edit',$item) }}"><x-ui-icon name="pencil" :size="17"/>{{ __('fintech.edit') }}</a>
            @if($item->status === 'active')
                <form method="POST" data-confirm="{{ __('fintech.confirm_action') }}" action="{{ route('subscriptions.change',$item) }}">@csrf @method('PATCH')
                    <button class="bt soft" name="action" value="pause"><x-ui-icon name="pause" :size="17"/>{{ __('subscriptions.pause') }}</button>
                </form>
            @endif
            @if($item->status === 'paused' && $canResume)
                <form method="POST" data-confirm="{{ __('fintech.confirm_action') }}" action="{{ route('subscriptions.change',$item) }}" class="flex flex-wrap items-end gap-2">@csrf @method('PATCH')
                    @if($item->auto_renew)
                        <label>{{ __('subscriptions.resume_date') }} <input type="date" name="resume_date" min="{{ $today }}" value="{{ old('resume_date', $resumeSuggestion?->toDateString()) }}" required></label>
                    @else
                        <p>{{ __('subscriptions.resume_without_charge') }}</p>
                    @endif
                    <button class="bt soft" name="action" value="resume"><x-ui-icon name="play" :size="17"/>{{ __('subscriptions.resume') }}</button>
                </form>
                @if($item->auto_renew)<p class="muted">{{ __('subscriptions.renewal_rule') }}</p>@endif
            @elseif($item->status === 'paused')
                <p>{{ __('subscriptions.resume_unavailable') }}</p>
            @endif
            @if(in_array($item->status,['active','paused'],true))
                <x-action-dialog id="cancel-subscription" :title="__('subscriptions.cancel_confirm')" :trigger="__('subscriptions.cancel')">
                    <form method="POST" action="{{ route('subscriptions.change',$item) }}">@csrf @method('PATCH')
                        <button class="button" name="action" value="cancel">{{ __('subscriptions.confirm') }}</button>
                    </form>
                </x-action-dialog>
            @endif
            @if($item->status !== 'archived')
                <form method="POST" data-confirm="{{ __('fintech.confirm_action') }}" action="{{ route('subscriptions.change',$item) }}">@csrf @method('PATCH')
                    <button class="bt soft" name="action" value="archive"><x-ui-icon name="archive" :size="17"/>{{ __('subscriptions.archive') }}</button>
                </form>
            @else
                <form method="POST" data-confirm="{{ __('fintech.confirm_action') }}" action="{{ route('subscriptions.change',$item) }}">@csrf @method('PATCH')
                    <button class="bt soft" name="action" value="restore"><x-ui-icon name="archive-restore" :size="17"/>{{ __('fintech.restore') }}</button>
                </form>
            @endif
            <x-action-dialog id="delete-subscription" :title="__('subscriptions.delete_confirm')" :trigger="__('subscriptions.delete')">
                <form method="POST" action="{{ route('subscriptions.destroy',$item) }}">@csrf @method('DELETE')
                    <button class="button" name="confirm" value="1">{{ __('subscriptions.confirm') }}</button>
                </form>
            </x-action-dialog>
        </div>
    </section>
    <div class="split">
        <section class="card pad">
            <h2>{{ __('fintech.plan_data') }}</h2>
            <div class="detailgrid">
                <div class="stat"><span>{{ __('fintech.price') }}</span><b>{{ $summary['price'] }}</b></div>
                <div class="stat"><span>{{ __('fintech.freq') }}</span><b><x-frequency :item="$item"/></b></div>
                @foreach(['monthly','annual'] as $period)
                    <div class="stat"><span>{{ __('subscriptions.'.$period.'_equivalent') }}</span><b>{{ $summary[$period] }}</b></div>
                @endforeach
                <div class="stat"><span>{{ __('catalog.category') }}</span><b class="cat" style="--cat:{{ config('fintech.categories.'.$item->expenseCategory->catalog_slug,'#77ced0') }}">{{ $item->expenseCategory->label() }}</b></div>
                <div class="stat"><span>{{ __('subscriptions.auto_renew') }}</span><b>{{ __($item->auto_renew ? 'fintech.yes' : 'fintech.no') }}</b></div>
                <div class="stat"><span>{{ __('subscriptions.next') }}</span><b>@if($nextRenewal)<time datetime="{{ $nextRenewal->toDateString() }}">{{ $nextRenewal->locale(app()->getLocale())->isoFormat('LL') }}</time>@else{{ __('subscriptions.'.$renewalReason) }}@endif</b></div>
                <div class="stat"><span>{{ __('account.currency') }}</span><b>{{ $item->currency }}</b></div>
                @if($item->url)<div class="stat"><span>{{ __('subscriptions.url') }}</span><a class="more" href="{{ $item->url }}" rel="noreferrer">{{ $item->url }}</a></div>@endif
            </div>
            @if($item->notes)<p class="whitespace-pre-wrap">{{ $item->notes }}</p>@endif
            <details class="extra">
                <summary>{{ __('v2.advanced') }} <x-ui-icon name="chevron-down" :size="17"/></summary>
                @if($firstPaymentMade !== null)<p>{{ __('subscriptions.'.($firstPaymentMade ? 'first_confirmed' : 'first_due')) }}</p>@endif
                <dl class="detail-grid">
                    @foreach(['start_date','anchor_date','trial_end_date','end_date'] as $date)
                @if($item->{$date})<div><dt>{{ __('subscriptions.'.$date) }}</dt><dd><time datetime="{{ $item->{$date}->toDateString() }}">{{ $item->{$date}->locale(app()->getLocale())->isoFormat('L') }}</time></dd></div>@endif
            @endforeach
            @if($item->payment_label)<div><dt>{{ __('subscriptions.payment_label') }}</dt><dd>{{ $item->payment_label }}</dd></div>@endif
                </dl>
                @if(($alertSettings = app(\App\Services\AlertPreferences::class))->available())
        @php($options = $alertSettings->forSubscription($item))
        <x-panel :title="__('alerts.subscription')" class="spaced">
            <form method="POST" action="{{ route('inbox.subscription.save', $item) }}" class="field-stack">
                @csrf @method('PUT')
                <label class="switchrow">{{ __('alerts.subscription_enabled') }}
                    <input class="switch" type="checkbox" name="enabled" value="1" @checked($options['enabled'])>
                </label>
                <label class="switchrow">{{ __('alerts.override_days') }}
                    <input class="switch" type="checkbox" name="override_days" value="1" @checked($options['days'] !== null)>
                </label>
                <fieldset>
                    <legend>{{ __('alerts.days') }}</legend>
                    @foreach(\App\Services\AlertPreferences::DAYS as $day)
                        <label class="bt soft">{{ trans_choice('alerts.lead', $day) }} <input type="checkbox" name="days[]" value="{{ $day }}" @checked(in_array($day, $options['days'] ?? [], true))></label>
                    @endforeach
                </fieldset>
                <button class="bt primary" type="submit">{{ __('account.save') }}</button>
            </form>
        </x-panel>
    @endif
            </details>
        </section>
        <section class="card upcoming">
            <header class="cardhead"><h2>{{ __('fintech.next_charges') }}</h2></header>
            @if($nextRenewal)
                @php($future = app(\App\Services\Recurrence::class)->dates($item, $nextRenewal, $nextRenewal->addYears(5)))
                @foreach($future as $date)
                    @break($loop->index >= 5)
                    <div class="uprow">
                        <time class="daynum" datetime="{{ $date->toDateString() }}"><b>{{ $date->day }}</b><small>{{ $date->locale(app()->getLocale())->isoFormat('MMM') }}</small></time>
                        <x-catalog-mark :service="$item->catalogService" :name="$item->name" :size="34"/>
                        <span class="upname"><b>{{ $item->name }}</b><small>{{ trans_choice('dashboard.countdown', (int) \Carbon\CarbonImmutable::parse($today,$date->timezone)->diffInDays($date)) }}</small></span>
                        <b>{{ $summary['price'] }}</b>
                    </div>
                @endforeach
            @else
                <p class="pad">{{ __('subscriptions.'.$renewalReason) }}</p>
            @endif
        </section>
    </div>
@endsection
