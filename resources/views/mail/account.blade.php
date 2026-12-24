<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head><meta charset="utf-8"><title>{{ $subject }}</title></head>
<body style="margin:0;background:#0d1420;color:#e7edf5;font-family:Arial,sans-serif">
<table role="presentation" width="100%" cellpadding="20" cellspacing="0"><tr><td align="center">
    <table role="presentation" width="100%" cellpadding="24" cellspacing="0" style="max-width:560px;background:#151e2c">
        <tr><td style="font-size:18px;font-weight:bold">
            <x-brand-logo context="mail" :link="false" :src="$brandSrc" />
        </td></tr>
        <tr><td>
            <h1 style="font-size:24px">{{ $subject }}</h1>
            <p>{{ $line }}</p>
            @if ($code)
                <p><strong style="font-family:monospace">{{ $code }}</strong></p>
                <p>{{ __('account.code_valid_for', ['minutes' => \App\Services\AccountCodes::MINUTES]) }}</p>
            @endif
            <p><a style="color:#5ce2b0" href="{{ $url }}">{{ $button }}</a></p>
        </td></tr>
    </table>
</td></tr></table>
</body>
</html>
