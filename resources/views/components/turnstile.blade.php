@props(['mode'])
@php($siteKey = \App\Http\Middleware\VerifyTurnstile::siteKey())
@if($siteKey)
    <div class="cf-turnstile" data-sitekey="{{ $siteKey }}" data-action="{{ $mode }}"
        data-theme="dark" data-language="{{ app()->getLocale() }}" data-size="flexible" data-refresh-expired="auto"></div>
    @error('cf-turnstile-response') <p role="alert">{{ $message }}</p> @enderror
    <noscript>{{ __('account.turnstile_unavailable') }}</noscript>
@elseif(\App\Http\Middleware\VerifyTurnstile::enabled())
    <p role="alert">{{ __('account.turnstile_unavailable') }}</p>
@endif
