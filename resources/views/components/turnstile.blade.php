@props(['mode', 'form' => null])
@php
    $siteKey = \App\Http\Middleware\VerifyTurnstile::siteKey();
    $rejected = session('feedback_form') === $form && $errors->has('cf-turnstile-response');
@endphp
@if($siteKey)
    <div id="turnstile-check" class="field" tabindex="-1"
        aria-describedby="turnstile-check-error" @if($rejected) data-verification-rejected @endif
        data-turnstile="{{ $siteKey }}" data-action="{{ $mode }}" data-language="{{ app()->getLocale() }}"
        @foreach (['pending', 'verified', 'error', 'expired', 'timeout', 'unavailable'] as $state)
            data-{{ $state }}="{{ __('feedback.'.$state) }}"
        @endforeach>
        <div data-turnstile-widget></div>
        <div class="zs-check" id="turnstile-check-error" role="status">
            <x-validation-check-icon />
            <span data-turnstile-status>{{ $rejected ? $errors->first('cf-turnstile-response') : __('feedback.pending') }}</span>
            <button type="button" data-turnstile-retry hidden>{{ __('feedback.retry') }}</button>
        </div>
    </div>
    <noscript>{{ __('account.turnstile_unavailable') }}</noscript>
@elseif(\App\Http\Middleware\VerifyTurnstile::enabled())
    <div class="zs-check" role="alert"><x-validation-check-icon /><span>{{ __('account.turnstile_unavailable') }}</span></div>
@endif
