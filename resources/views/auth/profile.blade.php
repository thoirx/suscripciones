@extends('layouts.app')

@section('title', __('ui.profile'))
@section('section', __('ui.profile'))

@section('content')
    <x-profile-layout area="account">
        <section class="card ac-box">
            <h2>{{ __('profile_settings.personal') }}</h2>
            <p>{{ __('profile_settings.personal_intro') }}</p>
            {{-- El cambio de correo exige la contraseña actual y conserva la reverificación del servidor. --}}
            <form method="POST" action="{{ route('profile.update') }}" class="ac-form" id="ac-account">
                @csrf @method('PATCH')
                <label for="ac-name">{{ __('profile_settings.display_name') }}
                    <input id="ac-name" name="name" autocomplete="name" maxlength="120" value="{{ old('name', $account->name) }}" required>
                </label>
                <label for="ac-email">{{ __('account.email') }}
                    <input id="ac-email" name="email" autocomplete="email" type="email" maxlength="254" value="{{ old('email', $account->email) }}" required>
                </label>
                <label for="ac-language">{{ __('ui.language') }}
                    <select id="ac-language" name="locale">
                        <option value="es" @selected(old('locale', $account->locale)==='es')>Español</option>
                        <option value="en" @selected(old('locale', $account->locale)==='en')>English</option>
                    </select>
                </label>
                <label for="ac-zone">{{ __('account.timezone') }}
                    <select id="ac-zone" name="timezone">
                        @foreach ($zones as $zone)
                            <option value="{{ $zone }}" @selected(old('timezone', $account->timezone) === $zone)>{{ str_replace('_', ' ', $zone) }}</option>
                        @endforeach
                    </select>
                </label>
                <details class="ac-extra" @if ($errors->has('current_password') || $errors->has('currency')) open @endif>
                    <summary>{{ __('v2.advanced') }}</summary>
                    <label for="currency">{{ __('account.currency') }}
                        <select id="currency" name="currency">
                            @foreach ($currencies as $currency)
                                <option @selected(old('currency', $account->currency) === $currency)>{{ $currency }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label for="email-password">{{ __('account.email_password') }}
                        <input id="email-password" type="password" name="current_password" autocomplete="current-password">
                    </label>
                </details>
                <div class="ac-bottom">
                    <button class="bt soft" type="reset">{{ __('budgets.discard') }}</button>
                    <button class="bt primary" type="submit"><x-ui-icon name="check" :size="16"/>{{ __('fintech.save_changes') }}</button>
                </div>
            </form>
        </section>

        <section class="card ac-box">
            <h2>{{ __('profile_settings.defaults') }}</h2>
            <p>{{ __('profile_settings.defaults_intro') }}</p>
            <details class="ac-reset">
                <summary class="bt danger"><x-ui-icon name="rotate-ccw" :size="16"/>{{ __('profile_settings.restore') }}</summary>
                <form method="POST" action="{{ route('profile.preferences.reset') }}">
                    @csrf
                    <button type="submit" class="bt danger">{{ __('profile_settings.confirm_restore') }}</button>
                </form>
            </details>
        </section>
    </x-profile-layout>
@endsection
