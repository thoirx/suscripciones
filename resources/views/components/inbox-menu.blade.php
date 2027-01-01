{{-- El avance y su contador se consultan dentro del titular autenticado. --}}
@props(['account','unread'=>0])
@inject('alerts', 'App\Services\AlertPreferences')
@php
    $recent = $alerts->recentInbox($alerts->inbox($account))->limit(3)->get();
    $contracts = $alerts->inboxSubscriptions($account, $recent->pluck('subscription_id')->filter()->all());
@endphp
<a {{ $attributes->class(['bell','new'=>$unread>0]) }} href="{{ route('inbox.index') }}"
    aria-label="{{ __('v2.inbox_count', ['count'=>$unread]) }}" aria-controls="workspace-inbox-preview"
    aria-expanded="false" data-inbox-preview>
    <x-ui-icon name="bell" :size="18" />
</a>
<section class="z-pop z-inbox-preview" id="workspace-inbox-preview" aria-labelledby="workspace-inbox-title" hidden>
    <h3 id="workspace-inbox-title">{{ __('v2.inbox') }} <span class="z-count bright" data-inbox-count>{{ $unread }}</span></h3>
    @forelse ($recent as $alert)
        @php
            $contract = $contracts->get($alert->subscription_id);
            $accountEvent = \App\Enums\AccountAlertKind::identify($alert->kind, $alert->label);
            $date = \Carbon\CarbonImmutable::parse($alert->event_date, $account->timezone)->locale(app()->getLocale());
        @endphp
        <a class="z-opt" href="{{ route('inbox.index') }}#message-{{ $alert->delivery_id }}">
            @if ($contract)
                <x-catalog-mark :service="$contract->catalogService" :name="$contract->name" :size="33" />
            @else
                <x-ui-icon name="bell" :size="22" />
            @endif
            <span>
                {{ $alert->label ?? $accountEvent?->title() ?? ($alert->kind === 'account' ? __('inbox_nova.type_account') : __('alerts.kind_'.$alert->kind)) }}
                <small>{{ $date->isoFormat('ll') }} @if ($contract) · {{ \App\Support\MoneyAmount::display($contract->amount_minor, $contract->currency) }} @endif</small>
            </span>
        </a>
    @empty
        <p class="z-result-message">{{ __('alerts.empty') }}</p>
    @endforelse
    <a class="z-inbox-link" href="{{ route('inbox.index') }}">{{ __('v2.open_inbox') }} <x-ui-icon name="arrow-right" :size="15" /></a>
</section>
