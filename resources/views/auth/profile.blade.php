@extends('layouts.app')

@section('title', __('ui.profile'))
@section('section', __('ui.profile'))

@section('content')
    <header class="pagehead"><div><h1>{{ __('v2.profile') }}</h1><p>{{ __('v2.profile_intro') }}</p></div></header>
    <div class="split">
        <div class="stack">
            <form method="POST" action="{{ route('profile.update') }}" class="card pad">
                @csrf @method('PATCH')
                <div class="servicepick">
                    <span class="ava">{{ collect(preg_split('/\s+/u',trim($account->name)))->take(2)->map(fn($part)=>mb_strtoupper(mb_substr($part,0,1)))->join('') }}</span>
                    <div><h2>{{ $account->name }}</h2><p>{{ $account->email }}</p></div>
                    <span class="chip active">{{ $account->rank->name }}</span>
                </div>
                <div class="formgrid">
                <div class="field"><label for="name">{{ __('account.name') }}</label>
                <input id="name" name="name" autocomplete="name" value="{{ old('name', $account->name) }}" required></div>
                <div class="field"><label for="email">{{ __('account.email') }}</label>
                <input id="email" name="email" autocomplete="email" type="email" value="{{ old('email', $account->email) }}" required></div>
                <div class="field"><label for="profile-lang">{{ __('ui.language') }}</label>
                    <select id="profile-lang" name="locale">
                        <option value="es" @selected($account->locale==='es')>Español</option>
                        <option value="en" @selected($account->locale==='en')>English</option>
                    </select>
                </div>
                <div class="field"><label for="timezone">{{ __('account.timezone') }}</label>
                <select id="timezone" name="timezone">
                    @foreach($zones as $zone)
                        <option @selected(old('timezone', $account->timezone) === $zone)>{{ $zone }}</option>
                    @endforeach
                </select></div>
                </div>
                <details class="extra" @if($errors->has('current_password')) open @endif>
                    <summary>{{ __('account.currency') }} · {{ __('account.email_password') }}</summary>
                <label for="currency">{{ __('account.currency') }}</label>
                <select id="currency" name="currency">
                    @foreach($currencies as $currency)
                        <option @selected(old('currency', $account->currency) === $currency)>{{ $currency }}</option>
                    @endforeach
                </select>
                <label for="email-password">{{ __('account.email_password') }}</label>
                <input id="email-password" type="password" name="current_password" autocomplete="current-password">
                </details>
                <div class="formfoot"><button class="bt primary"><x-ui-icon name="check" :size="17"/>{{ __('fintech.save_changes') }}</button></div>
            </form>
            <section class="card pad">
                <h2>{{ __('fintech.security') }}</h2>
                <div class="stat"><span>{{ __('account.password') }}</span>
                    <button type="button" class="bt soft small" data-dialog="change-password"><x-ui-icon name="key-round" :size="17"/>{{ __('fintech.change_password') }}</button>
                </div>
                <div class="stat"><span>{{ __('fintech.session') }}</span><button type="submit" class="bt soft small" form="logout"><x-ui-icon name="log-out" :size="17"/>{{ __('ui.logout') }}</button></div>
            </section>
            <dialog id="change-password" aria-labelledby="password-title">
            <header class="cardhead"><h2 id="password-title">{{ __('fintech.change_password') }}</h2><button class="bt ib" data-close-dialog aria-label="{{ __('v2.close') }}"><x-ui-icon name="x" :size="17"/></button></header>
            <form method="POST" action="{{ route('profile.password') }}" class="pad field-stack">
                @csrf @method('PUT')
                <label for="current-password">{{ __('account.current_password') }}</label>
                <input id="current-password" type="password" name="current_password" autocomplete="current-password" required>
                <label for="new-password">{{ __('account.password') }}</label>
                <input id="new-password" type="password" name="password" autocomplete="new-password" required>
                <label for="confirm-password">{{ __('account.confirm_password') }}</label>
                <input id="confirm-password" type="password" name="password_confirmation" autocomplete="new-password" required>
                <button class="button button-primary"><x-ui-icon name="check" :size="17"/>{{ __('fintech.save_changes') }}</button>
            </form>
        </dialog>
    </div>
        @if(app(\App\Services\AlertPreferences::class)->available())
            <x-alert-column/>
        @endif
    </div>
@endsection
