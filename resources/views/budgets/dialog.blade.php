{{-- El modal comparte el formulario. El retorno usa origen, período y moneda validados. --}}
@php
    $limitKey = 'limits.'.$currency;
    $budgetId = 'budget-'.$currency;
@endphp
<x-nova-dialog :id="$budgetId" :title="__('budgets.monthly').' · '.$currency"
    :data-budget-reopen="session('budget_failed_currency') === $currency ? 'true' : null">
    <form method="POST" action="{{ route('budgets.update') }}" class="budget-dialog-form" data-budget-form>
        @csrf @method('PUT')
        <input type="hidden" name="source" value="{{ $source }}">
        <input type="hidden" name="period" value="{{ $today->format('Y-m') }}">
        <input type="hidden" name="currency" value="{{ $currency }}">
        @isset($horizon)<input type="hidden" name="horizon" value="{{ $horizon }}">@endisset
        @isset($chart)<input type="hidden" name="chart" value="{{ $chart }}">@endisset
        @isset($saving)<input type="hidden" name="saving" value="{{ $saving }}">@endisset
        <p>{{ __('budgets.goal') }} <time datetime="{{ $today->format('Y-m') }}">{{ $today->locale(app()->getLocale())->isoFormat('MMMM YYYY') }}</time>.</p>
        <input type="hidden" name="baseline[{{ $currency }}]" value="{{ $budget['limit'] }}">
        @if ($source === 'dashboard' && $budget['limit'] !== null)
            <div class="stat"><span>{{ __('budgets.monthly') }}</span><b>{{ \App\Support\MoneyAmount::display($budget['limit'], $currency) }}</b></div>
            <div class="stat"><span>{{ __('dashboard.monthly_spend') }}</span><b>{{ \App\Support\MoneyAmount::display($budget['spent'], $currency) }}</b></div>
            <p>@include('budgets.balance')</p>
        @endif
        <label for="{{ $budgetId }}-amount">{{ __('budgets.amount') }} ({{ $currency }})</label>
        <input id="{{ $budgetId }}-amount" name="limits[{{ $currency }}]" inputmode="decimal" type="text" maxlength="12"
            required value="{{ old($limitKey, $budget['limit'] === null ? '' : \App\Support\MoneyAmount::input($budget['limit'], $currency)) }}"
            @if ($errors->has($limitKey) || $errors->has('period') || $errors->has('conflict')) aria-invalid="true" aria-describedby="{{ $budgetId }}-error" @endif>
        @if (session('budget_failed_currency') === $currency && $errors->any())
            <p class="form-error" id="{{ $budgetId }}-error" role="alert">{{ $errors->first($limitKey) ?: $errors->first() }}</p>
        @endif
        <button class="bt primary" type="submit"><x-ui-icon name="check" :size="17"/>{{ __('budgets.save') }}</button>
        @if ($source === 'dashboard')
            <a class="z-text" href="{{ route('subscriptions.index', ['currency' => $currency]) }}">{{ __('ui.subscriptions') }}</a>
        @endif
    </form>
</x-nova-dialog>
