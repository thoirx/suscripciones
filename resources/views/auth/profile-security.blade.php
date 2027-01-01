@extends('layouts.app')

@section('title', __('fintech.security'))
@section('section', __('ui.profile'))

@section('content')
    <x-profile-layout area="security">
        <section class="card ac-box" id="profile-security">
            <h2>{{ __('profile_settings.password_access') }}</h2>
            <p>{{ __('profile_settings.password_intro') }}</p>
            <details class="ac-reset" @if ($errors->hasAny(['current_password', 'password', 'password_confirmation'])) open @endif>
                <summary class="bt soft"><x-ui-icon name="key-round" :size="16"/>{{ __('fintech.change_password') }}</summary>
                <form method="POST" action="{{ route('profile.password') }}" class="field-stack">
                    @csrf @method('PUT')
                    <label for="current-password">{{ __('account.current_password') }}</label>
                    <input id="current-password" type="password" name="current_password" autocomplete="current-password" required>
                    <label for="new-password">{{ __('account.password') }}</label>
                    <input id="new-password" type="password" name="password" autocomplete="new-password" required>
                    <label for="confirm-password">{{ __('account.confirm_password') }}</label>
                    <input id="confirm-password" type="password" name="password_confirmation" autocomplete="new-password" required>
                    <button class="bt primary" type="submit"><x-ui-icon name="check" :size="16"/>{{ __('fintech.save_changes') }}</button>
                </form>
            </details>
        </section>
        <section class="card ac-box" aria-labelledby="sessions-title">
            <div class="ac-header"><h2 id="sessions-title">{{ __('profile_settings.active_sessions') }}</h2></div>
            {{-- Solo se muestran metadatos generales. La referencia de una sesión va en el cuerpo DELETE. --}}
            @if ($available && $sessions)
                <ul class="ac-session-list">
                    @foreach ($sessions as $session)
                        @php
                            $description = implode(' · ', array_filter([$session['browser'] ?? __('profile_settings.browser'), $session['platform']]));
                            $activity = \Illuminate\Support\Carbon::createFromTimestamp($session['activity'], auth()->user()->timezone);
                        @endphp
                        <li class="ac-channel" data-device="{{ $session['current'] ? 'current' : 'other' }}">
                            <span @class(['ac-chip', 'ac-mail' => $session['mobile'], 'ac-web' => !$session['mobile']])><x-ui-icon :name="$session['mobile'] ? 'smartphone' : 'monitor'" :size="19"/></span>
                            <div class="ac-grow"><b>{{ $description }}</b><small>
                                <time datetime="{{ $activity->toIso8601String() }}">{{ $activity->locale(app()->getLocale())->isoFormat('LLL') }}</time>
                            </small></div>
                            @if ($session['current'])
                                <span class="chip active">{{ __('profile_settings.current') }}</span>
                            @else
                                <details class="ac-revoke" data-revoke-session>
                                    <summary class="bt small danger" aria-label="{{ __('profile_settings.revoke_device', ['device' => $description]) }}">{{ __('profile_settings.revoke') }}</summary>
                                    <form method="POST" action="{{ route('profile.sessions.destroy') }}">
                                        @csrf @method('DELETE')
                                        <input type="hidden" name="session_reference" value="{{ $session['reference'] }}">
                                        <button class="bt small danger" type="submit">{{ __('profile_settings.confirm_revoke') }}</button>
                                    </form>
                                </details>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @else
                <p>{{ __($available ? 'profile_settings.no_sessions' : 'profile_settings.session_store') }}</p>
            @endif
            <button type="submit" class="ac-action" form="logout"><x-ui-icon name="log-out" :size="16"/>{{ __('ui.logout') }}</button>
        </section>
    </x-profile-layout>
@endsection
