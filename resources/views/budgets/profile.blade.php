@extends('layouts.app')

@section('title', __('budgets.settings'))
@section('section', __('budgets.account_tab'))

@section('content')
    <x-profile-layout area="budget">
        <section class="card ac-box">
            <h2>{{ __('budgets.monthly') }}</h2>
            <p>{{ __('budgets.compare') }}</p>
            <form id="ac-budget" method="POST" action="{{ route('budgets.update') }}">
                @csrf @method('PUT')
                <input type="hidden" name="source" value="profile">
                <input type="hidden" name="period" value="{{ $today->format('Y-m') }}">
                @if ($errors->any())
                    <p role="alert" class="form-error">{{ $errors->first() }}</p>
                @endif
                @foreach ($summaries as $currency => $budget)
                    @php
                        $field = 'limits.'.$currency;
                        $id = 'limit-'.$currency;
                    @endphp
                    <div class="ac-money" data-budget-currency="{{ $currency }}"
                        data-budget-limit="{{ $budget['limit'] }}" data-budget-spent="{{ $budget['spent'] }}">
                        <input type="hidden" name="baseline[{{ $currency }}]" value="{{ $budget['limit'] }}">
                        <label for="{{ $id }}">{{ __('budgets.limit') }} · {{ $currency }}
                            <input id="{{ $id }}" name="limits[{{ $currency }}]" inputmode="decimal" type="text" maxlength="12"
                                value="{{ old($field, $budget['limit'] === null ? '' : \App\Support\MoneyAmount::input($budget['limit'], $currency)) }}"
                                @error($field) aria-invalid="true" aria-describedby="{{ $id }}-error" @enderror>
                            @error($field)<small class="form-error" id="{{ $id }}-error">{{ $message }}</small>@enderror
                        </label>
                        <div @class(['ac-progress', 'budget-over' => $budget['excess'] > 0])>
                            <div>
                                <strong>{{ \App\Support\MoneyAmount::display($budget['spent'], $currency) }}</strong>
                                @if ($budget['limit'] !== null)
                                    <span data-budget-percent="{{ $budget['percent'] }}">{{ $budget['percent'] === null ? __('budgets.percent_undefined') : $budget['percent'].' %' }}</span>
                                @endif
                            </div>
                            @if ($budget['limit'] !== null)
                                <progress max="100" value="{{ $budget['progress'] }}" aria-label="{{ __('budgets.used') }} · {{ $currency }}"></progress>
                                <small>@include('budgets.balance')</small>
                            @else
                                <small>{{ __('budgets.not_set') }}</small>
                            @endif
                        </div>
                    </div>
                @endforeach
                <div class="ac-bottom">
                    <button class="bt soft" type="reset">{{ __('budgets.discard') }}</button>
                    <button class="bt primary" type="submit"><x-ui-icon name="check" :size="16"/>{{ __('budgets.save') }}</button>
                </div>
            </form>
        </section>
    </x-profile-layout>
@endsection
