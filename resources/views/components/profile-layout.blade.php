{{-- Las cuatro pestañas comparten cabecera y ficha. Cada enlace funciona también sin JavaScript. --}}
@props(['area'])
@php
    $account = auth()->user();
    $tabs = [
        ['account', 'profile.edit', 'circle-user-round', 'budgets.account_tab'],
        ['alerts', 'inbox.settings', 'bell', 'budgets.reminders_tab'],
        ['budget', 'profile.budgets', 'wallet', 'budgets.settings'],
        ['security', 'profile.security', 'shield-check', 'fintech.security'],
    ];
@endphp
<div class="nova-budget-profile">
    <header class="pagehead page-head">
        <div><h1>{{ __('v2.profile') }}</h1><p>{{ __('budgets.profile_intro') }}</p></div>
    </header>
    <div class="ac-profile">
        <aside class="card ac-user">
            <div class="ac-cover">
                <svg viewBox="0 0 360 142" preserveAspectRatio="xMidYMid slice" aria-hidden="true">
                    @for ($line = 0; $line < 16; $line++)
                        <path fill="none" stroke="#79f5cd" opacity="{{ .1 + $line * .015 }}"
                            d="M-50 {{ 120 + $line * 4 }}Q{{ 65 + $line * 4 }} {{ -45 + $line * 3 }} 185 {{ 43 + $line * 3 }}T450 {{ -70 + $line * 5 }}"/>
                    @endfor
                </svg>
                <span aria-hidden="true">{{ collect(preg_split('/\s+/u', trim($account->name)))->take(2)->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))->join('') }}</span>
            </div>
            <h2>{{ $account->name }}</h2>
            <small>{{ $account->email }}</small>
            <div class="ac-tags"><span class="chip">{{ $account->rank->name }}</span><span class="chip active"><x-ui-icon name="badge-check" :size="14"/>{{ __('budgets.verified') }}</span></div>
            <nav class="ac-tabs" aria-label="{{ __('budgets.personal_settings') }}">
                @foreach ($tabs as [$key, $route, $icon, $label])
                    @if ($key !== 'alerts' || app(\App\Services\AlertPreferences::class)->available())
                        <a href="{{ route($route) }}" @if ($area === $key) aria-current="page" @endif>
                            <x-ui-icon :name="$icon" :size="18"/>{{ __($label) }}<x-ui-icon name="chevron-right" :size="16"/>
                        </a>
                    @endif
                @endforeach
            </nav>
        </aside>
        <div class="ac-stack">
            {{ $slot }}
        </div>
    </div>
</div>
