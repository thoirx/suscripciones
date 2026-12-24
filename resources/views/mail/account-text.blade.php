ZanevSpace

{{ $subject }}

{{ $line }}

@if ($code)
{{ $code }}
{{ __('account.code_valid_for', ['minutes' => \App\Services\AccountCodes::MINUTES]) }}

@endif
{{ $button }}: {{ $url }}
