@extends('layouts.app')

@section('title', __('subscriptions.'.($item->exists ? 'edit' : 'create')))
@section('section', __('ui.subscriptions'))

@section('content')
    <header class="pagehead">
        <div><h1>{{ __('subscriptions.'.($item->exists ? 'edit' : 'create')) }}</h1></div>
        <div class="actions"><a class="bt soft" href="{{ route('subscriptions.index') }}"><x-ui-icon name="arrow-left" :size="17"/>{{ __('fintech.mine') }}</a></div>
    </header>
    <form class="split" id="subForm" data-subscription-form method="POST" action="{{ $item->exists ? route('subscriptions.update',$item) : route('subscriptions.store') }}">
        @csrf
        @if($item->exists) @method('PUT') @endif
        @unless($item->exists)<input type="hidden" name="from_picker" value="1">@endunless
        @if($service)<input type="hidden" name="catalog_service_id" value="{{ $service?->id }}">@endif
        <section class="card pad">
            <div class="servicepick">
                <x-catalog-mark :service="$service" :name="$item->name" :size="48"/>
                <div><h2>{{ $service?->name ?? $item->name ?? __('fintech.custom_service') }}</h2>
                    <p>{{ $service?->category?->label() ?? __('fintech.plans') }}</p>
                </div>
                @unless($item->exists)<button class="bt soft small" type="button" data-dialog="service-picker"><x-ui-icon name="layout-grid" :size="17"/>{{ __('fintech.catalog') }}</button>@endunless
            </div>
            <div class="formgrid">
            <label class="field" for="subscription-name"><span>{{ __('fintech.service_name') }}</span>
            <input id="subscription-name" placeholder="Netflix" name="name" value="{{ old('name',$item->name ?? $service?->name) }}" maxlength="160" required></label>
            <label class="field" for="expense-category"><span>{{ __('catalog.category') }}</span>
            <select id="expense-category" name="expense_category_id" required>
                <option value="">{{ __('subscriptions.pick_category') }}</option>
                @foreach($categories as $category)
                    <option value="{{ $category->id }}" @selected((int) old('expense_category_id',$selectedCategory) === $category->id)>{{ $category->label() }}</option>
                @endforeach
            </select></label>
                <label class="field"><span>{{ __('fintech.price') }} (<span data-price-unit>{{ old('currency',$item->currency ?? auth()->user()->currency) }}</span>)</span><input class="block w-full" name="amount" placeholder="0,00" inputmode="decimal" value="{{ old('amount',$item->exists ? \App\Support\MoneyAmount::input($item->amount_minor,$item->currency) : null) }}" required></label>
                <label class="field"><span>{{ __('fintech.freq') }}</span>
                    <select class="block w-full" data-frequency-presets>
                        @foreach(trans('subscriptions.presets') as $preset => $label)
                            <option value="{{ $preset }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="field"><span>{{ __('subscriptions.next') }}</span>
                    <input class="block w-full" type="date" name="anchor_date" value="{{ old('anchor_date',$item->anchor_date?->toDateString() ?? \Carbon\CarbonImmutable::parse($today)->addMonthNoOverflow()->toDateString()) }}" required>
                </label>
                @if($canSetPlan)
                <label class="field"><span>{{ __('fintech.plan') }}</span><input type="text" name="plan" placeholder="Premium" value="{{ old('plan',$item->plan) }}" maxlength="120"></label>
            @endif
            </div>
            <input type="hidden" name="auto_renew" value="0">
            <label class="toggle">
                <div><b>{{ __('subscriptions.auto_renew') }}</b><small>{{ __('fintech.automatic') }}</small></div>
                <input class="switch" type="checkbox" name="auto_renew" value="1" @checked(old('auto_renew',$item->auto_renew ?? true))>
            </label>
            <details class="extra" @if($errors->any()) open @endif>
                <summary>{{ __('fintech.extras') }} <x-ui-icon name="chevron-down" :size="17"/></summary>
                <div class="formgrid">
                <label class="field"><span>{{ __('account.currency') }}</span>
                    <select class="block w-full" name="currency">@foreach($currencies as $currency)
                        <option @selected(old('currency',$item->currency ?? auth()->user()->currency) === $currency)>{{ $currency }}</option>
                    @endforeach</select>
                </label>
                <label class="field"><span>{{ __('subscriptions.frequency_unit') }}</span>
                    <select class="block w-full" name="frequency_unit">@foreach($units as $unit)
                        <option value="{{ $unit }}" @selected(old('frequency_unit',$item->frequency_unit ?? 'month') === $unit)>{{ __('subscriptions.'.$unit) }}</option>
                    @endforeach</select>
                </label>
                <label class="field"><span>{{ __('subscriptions.frequency_interval') }}</span><input class="block w-full" name="frequency_interval" type="number" min="1" max="100" step="1" value="{{ old('frequency_interval',$item->frequency_interval ?? 1) }}" required></label>
                @foreach(['start_date','trial_end_date','end_date'] as $date)
                    <label class="field"><span>{{ __('subscriptions.'.$date) }}</span>
                        <input class="block w-full" type="date" name="{{ $date }}" value="{{ old($date,$item->{$date}?->toDateString() ?? (in_array($date,['start_date','anchor_date'],true) ? $today : null)) }}" @required(in_array($date,['start_date','anchor_date'],true))>
                    </label>
                @endforeach
            </div>
            @unless($item->exists)
                <input type="hidden" name="first_payment_made" value="0">
                <label class="field"><input type="checkbox" name="first_payment_made" value="1" @checked(old('first_payment_made'))>
                    {{ __('subscriptions.first_payment_made') }}</label>
            @else
                @if($firstPaymentMade !== null)
                    <p class="muted">{{ __('subscriptions.'.($firstPaymentMade ? 'first_confirmed' : 'first_due')) }}</p>
                @endif
            @endunless
            <label class="field"><span>{{ __('subscriptions.renewal_override') }}</span>
                <input class="block w-full" type="date" name="renewal_override" min="{{ $today }}" value="{{ old('renewal_override') }}">
            </label>
            @if($schedule['legacy_date'])
                <p>{{ __('subscriptions.legacy_date_notice', ['date' => $schedule['legacy_date']]) }}</p>
            @elseif($schedule['override'])
                <p>{{ __('subscriptions.override_notice', ['date' => $schedule['override']]) }}</p>
            @endif
            @if($schedule['legacy_date'] || $schedule['override'] || $item->resume_date)
                <label class="field"><span>{{ __('subscriptions.renewal_choice') }}</span>
                    <select class="block" name="renewal_choice">
                        <option value="">{{ __('subscriptions.leave_date') }}</option>
                        @if($schedule['legacy_date'])
                            <option value="keep" @selected(old('renewal_choice') === 'keep')>{{ __('subscriptions.keep_exception') }}</option>
                        @endif
                        <option value="clear" @selected(old('renewal_choice') === 'clear')>{{ __('subscriptions.clear_exception') }}</option>
                    </select>
                </label>
            @endif
            <p class="muted">{{ __('subscriptions.renewal_rule') }}</p>
                <fieldset class="field-stack">
            <legend class="sr-only">{{ __('subscriptions.group_details') }}</legend>
            <label for="payment-label">{{ __('subscriptions.payment_label') }}</label>
            <input id="payment-label" name="payment_label" value="{{ old('payment_label',$item->payment_label) }}" maxlength="120">
            <label for="subscription-url">{{ __('subscriptions.url') }}</label>
            <input id="subscription-url" name="url" type="url" value="{{ old('url',$item->url) }}" maxlength="500">
            <label for="notes">{{ __('subscriptions.notes') }}</label>
            <textarea id="notes" name="notes" maxlength="8000" rows="4">{{ old('notes',$item->notes) }}</textarea>
            </fieldset>
                <button type="submit" class="bt soft small" name="preview_renewal" value="1">{{ __('subscriptions.preview') }}</button>
            </details>
            <div class="formfoot">
                <a class="bt soft" href="{{ $item->exists ? route('subscriptions.show',$item) : route('subscriptions.index') }}">{{ __('ui.cancel') }}</a>
                <button type="submit" class="bt primary"><x-ui-icon name="check" :size="17"/>{{ __($item->exists ? 'fintech.save_changes' : 'fintech.save_plan') }}</button>
            </div>
        </section>
        <aside class="card pad preview" id="preview" data-subscription-summary aria-live="polite">
            <h2>{{ __('fintech.predicted') }}</h2>
            <div class="estimate"><x-wave/><small>{{ __('subscriptions.monthly_equivalent') }}</small>
                <strong data-summary="monthly">{{ $summary['monthly'] ?? '—' }}</strong>
            </div>
            <div class="stat"><span>{{ __('calendar.service') }}</span><b data-summary="name">{{ $summary['name'] ?? $item->name ?? $service?->name ?? '—' }}</b></div>
            @foreach(['price'=>'amount','annual'=>'annual_equivalent','next'=>'next','trial'=>'trial_end_date','end'=>'end_date'] as $key => $label)
                <div class="stat" @if(in_array($key,['trial','end']) && empty($summary[$key])) hidden @endif>
                    <span>{{ $key==='price' ? __('fintech.price') : __('subscriptions.'.$label) }}</span>
                    <b data-summary="{{ $key }}">{{ $summary[$key] ?? '—' }}</b>
                </div>
            @endforeach
            <p class="hint" data-summary-message data-incomplete="{{ __('subscriptions.summary_incomplete') }}"
               data-unavailable="{{ __('subscriptions.summary_unavailable') }}">{{ empty($summary) ? __('subscriptions.summary_incomplete') : __('fintech.forecast_hint') }}</p>
        </aside>
    </form>
    @unless($item->exists)
        <dialog id="service-picker" aria-labelledby="pick-title">
            <header class="cardhead"><h2 id="pick-title">{{ __('fintech.choose_service') }}</h2>
                <button class="bt ib" type="button" data-close-dialog aria-label="{{ __('v2.close') }}"><x-ui-icon name="x" :size="17"/></button>
            </header>
            <label class="inputIcon"><x-ui-icon name="search" :size="17"/><input autofocus type="search" aria-label="{{ __('fintech.search') }}" placeholder="{{ __('fintech.hint') }}"></label>
            <div class="picker-list">
                @foreach($picker as $choice)
                    <button class="finderitem" type="button" data-service="{{ $choice->id }}" data-name="{{ $choice->name }}" data-category="{{ $choice->category->expenseSuggestion?->id }}">
                        <x-catalog-mark :service="$choice" :size="29"/>{{ $choice->name }}<small>{{ $choice->category->label() }}</small>
                    </button>
                @endforeach
                <p hidden>{{ __('v2.no_results') }}</p>
            </div>
        </dialog>
    @endunless
@endsection
