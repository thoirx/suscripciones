@extends('layouts.app')

@section('title', __('subscriptions.'.($item->exists ? 'edit' : 'create')))
@section('section', __('ui.subscriptions'))

@section('content')
    @php
        $editing = $item->exists;
        $back = $editing ? route('subscriptions.show', $item) : route('subscriptions.index');
        $presets = trans('subscriptions.presets');
        $preset = old('frequency_interval', $item->frequency_interval ?? 1).':'.old('frequency_unit', $item->frequency_unit ?? 'month');
        $anchor = old('anchor_date', $item->anchor_date?->toDateString() ?? \Carbon\CarbonImmutable::parse($today)->addMonthNoOverflow()->toDateString());
    @endphp
    {{-- El formulario conserva validación, fechas civiles y opciones avanzadas dentro del desplegable de la referencia. --}}
    <div class="sub-root" data-sub-page="{{ $editing ? 'editar' : 'anadir' }}">
        <a class="sub-back" href="{{ $back }}"><x-ui-icon name="arrow-left" :size="17" />{{ __($editing ? 'nova-lifecycle.back_detail' : 'fintech.mine') }}</a>
        <header class="pagehead page-head">
            <div><h1>{{ __('subscriptions.'.($editing ? 'edit' : 'create')) }}</h1></div>
            <a class="btn" href="{{ route('catalog.index') }}"><x-ui-icon name="layout-grid" :size="16" />{{ __('nova-lifecycle.catalogue') }}</a>
        </header>
        <div class="sub-split">
            <form class="card sub-form" id="subForm" data-subscription-form method="POST" action="{{ $editing ? route('subscriptions.update',$item) : route('subscriptions.store') }}">
                @csrf
                @if($editing) @method('PUT') @endif
                <input type="hidden" name="from_picker" value="1">
                @if ($service || $editing)<input type="hidden" name="catalog_service_id" value="{{ old('catalog_service_id', $service?->id) }}">@endif
                <div class="sub-service-line">
                    <div class="sub-id" data-selected-service>
                        @if ($service)<x-catalog-mark :service="$service" :size="42" />
                        @else <span class="sub-custom"><x-ui-icon name="shapes" :size="22" /></span>@endif
                        <span><b>{{ $service?->name ?? __('nova-lifecycle.custom') }}</b><small>{{ $service?->category?->label() }}</small></span>
                    </div>
                    <button class="btn small" type="button" data-dialog="service-picker" aria-haspopup="dialog">
                        <x-ui-icon name="search" :size="15" /><span data-picker-label data-change="{{ __('nova-lifecycle.change') }}" data-pick="{{ __('nova-lifecycle.pick') }}">{{ __($service ? 'nova-lifecycle.change' : 'nova-lifecycle.pick') }}</span>
                    </button>
                </div>
                <div class="sub-fields">
                    <div class="sub-field">
                        <label for="subscription-name">{{ __('fintech.service_name') }}</label>
                        <input id="subscription-name" name="name" value="{{ old('name',$item->name ?? $service?->name) }}" maxlength="160" placeholder="{{ __('nova-lifecycle.name_hint') }}" required>
                    </div>
                    @if ($canSetPlan)
                        <div class="sub-field">
                            <label for="subscription-plan">{{ __('v2.plan') }} <span>({{ __('nova-lifecycle.optional') }})</span></label>
                            <input id="subscription-plan" name="plan" value="{{ old('plan',$item->plan) }}" maxlength="120" placeholder="Premium">
                        </div>
                    @endif
                    <div class="sub-field">
                        <label for="expense-category">{{ __('catalog.category') }}</label>
                        <select id="expense-category" name="expense_category_id" required>
                            <option value="">{{ __('subscriptions.pick_category') }}</option>
                            @foreach ($categories as $category)
                                <option value="{{ $category->id }}" @selected((int) old('expense_category_id',$selectedCategory) === $category->id)>{{ $category->label() }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="sub-field">
                        <label for="subscription-cycle">{{ __('nova-lifecycle.cycle') }}</label>
                        <select id="subscription-cycle" data-frequency-presets>
                            @foreach ($presets as $value => $label)
                                <option value="{{ $value }}" @selected($value === (isset($presets[$preset]) ? $preset : 'custom'))>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="sub-field">
                        <label for="subscription-amount">{{ __('nova-lifecycle.price') }}</label>
                        <div class="sub-price-row">
                            <input id="subscription-amount" name="amount" inputmode="decimal" value="{{ old('amount',$editing ? str_replace('.',app()->isLocale('es') ? ',' : '.',\App\Support\MoneyAmount::input($item->amount_minor,$item->currency)) : null) }}" maxlength="14" placeholder="{{ app()->isLocale('es') ? '0,00' : '0.00' }}" required>
                            <select name="currency" aria-label="{{ __('account.currency') }}">
                                @foreach ($currencies as $currency)
                                    <option @selected(old('currency',$item->currency ?? auth()->user()->currency) === $currency)>{{ $currency }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="sub-field">
                        <label for="subscription-anchor">{{ __('subscriptions.anchor_date') }}</label>
                        <input id="subscription-anchor" type="date" name="anchor_date" value="{{ $anchor }}" required>
                    </div>
                </div>
                <input type="hidden" name="auto_renew" value="0">
                <label class="sub-switch-label sub-recurring">
                    <span><b>{{ __('subscriptions.auto_renew') }}</b><small>{{ __('nova-lifecycle.scheduled_hint') }}</small></span>
                    <input type="checkbox" role="switch" name="auto_renew" value="1" @checked(old('auto_renew',$item->auto_renew ?? true))>
                </label>
                <details class="sub-extras" @if(old('notes',$item->notes) || $errors->any()) open @endif>
                    <summary><x-ui-icon name="notebook-pen" :size="17" />{{ __('nova-lifecycle.notes_title') }}<x-ui-icon name="chevron-down" :size="16" /></summary>
                    <div class="sub-fields">
                        <div class="sub-field sub-full"><label for="subscription-url">{{ __('nova-lifecycle.website') }}</label>
                            <input id="subscription-url" name="url" type="url" value="{{ old('url',$item->url) }}" maxlength="500" placeholder="https://"></div>
                        <div class="sub-field sub-full"><label for="notes">{{ __('subscriptions.notes') }}</label>
                            <textarea id="notes" name="notes" maxlength="8000" rows="3" placeholder="{{ __('nova-lifecycle.notes_hint') }}">{{ old('notes',$item->notes) }}</textarea></div>
                    </div>
                    @include('subscriptions.schedule-fields')
                </details>
                <div class="sub-save">
                    <a class="btn ghost" href="{{ $back }}">{{ __('ui.cancel') }}</a>
                    <button type="submit" class="btn primary"><x-ui-icon name="check" :size="18" />{{ __($editing ? 'fintech.save_changes' : 'nova-lifecycle.save') }}</button>
                </div>
            </form>
            <aside class="sub-summary-wrap">
                <div class="card sub-preview" id="sub-preview" data-subscription-summary aria-live="polite" aria-label="{{ __('subscriptions.summary') }}">
                    <div class="sub-preview-hero">
                        <span class="sub-id"><x-catalog-mark :service="$service" :name="$item->name" :size="46" data-preview-logo />
                            <span><b data-summary="name">{{ $summary['name'] ?? $item->name ?? $service?->name ?? __('nova-lifecycle.custom') }}</b>
                                <small data-preview-category data-category="{{ $service?->category?->label() }}">{{ ($summary['plan'] ?? null) ?: $service?->category?->label() }}</small></span></span>
                        <p>{{ __('subscriptions.monthly_equivalent') }}</p>
                        <strong data-summary="monthly">{{ $summary['monthly'] ?? '—' }}</strong>
                        <small><span data-summary="annual">{{ $summary['annual'] ?? '—' }}</span> {{ __('nova-lifecycle.annual_suffix') }}</small>
                    </div>
                    <div class="sub-preview-bottom">
                        <dl class="sub-preview-data">
                            @foreach (['price'=>'nova-lifecycle.per_cycle','frequency'=>'nova-lifecycle.cycle','next'=>'nova-lifecycle.next_charge',
                                'trial'=>'subscriptions.trial_end_date','end'=>'subscriptions.end_date'] as $key => $label)
                                <div @if(in_array($key,['trial','end'],true) && empty($summary[$key])) hidden @endif>
                                    <dt>{{ __($label) }}</dt><dd data-summary="{{ $key }}">{{ $summary[$key] ?? '—' }}</dd>
                                </div>
                            @endforeach
                        </dl>
                        @include('subscriptions.forecast', ['forecast'=>$summary['forecast'] ?? null])
                        <p class="sub-no-auto" data-summary-message data-incomplete="{{ __('subscriptions.summary_incomplete') }}"
                           data-unavailable="{{ __('subscriptions.summary_unavailable') }}" data-no-charges="{{ __('nova-lifecycle.no_charges') }}"
                           @if(!empty($summary['forecast'])) hidden @endif>{{ empty($summary) ? __('subscriptions.summary_incomplete') : __('nova-lifecycle.no_charges') }}</p>
                    </div>
                </div>
                <div class="sub-notice"><x-ui-icon name="shield-check" :size="17" /><span>{{ __('nova-lifecycle.forecast_notice') }}</span></div>
            </aside>
        </div>
        <x-nova-dialog id="service-picker" :title="__('fintech.choose_service')" :close-first="false">
            <div id="sub-picker">
                <label class="sub-search"><x-ui-icon name="search" :size="17" /><input autofocus type="search" aria-label="{{ __('fintech.search') }}" placeholder="{{ __('fintech.hint') }}"></label>
                <div class="sub-picker-results">
                    <button type="button" data-service="" data-name="{{ __('nova-lifecycle.custom') }}" data-category="">
                        <span class="sub-id"><span class="sub-custom"><x-ui-icon name="shapes" :size="18" /></span><b>{{ __('nova-lifecycle.custom') }}</b></span>
                    </button>
                    @foreach ($picker as $choice)
                        <button type="button" data-service="{{ $choice->id }}" data-name="{{ $choice->name }}" data-category="{{ $choice->category->expenseSuggestion?->id }}">
                            <span class="sub-id"><x-catalog-mark :service="$choice" :size="29"/><b>{{ $choice->name }}</b></span><small>{{ $choice->category->label() }}</small>
                        </button>
                    @endforeach
                    <p hidden>{{ __('v2.no_results') }}</p>
                </div>
            </div>
        </x-nova-dialog>
    </div>
@endsection
