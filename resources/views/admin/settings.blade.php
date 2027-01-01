@extends('layouts.app')

@section('title', __('admin_settings.title'))
@section('section', __('admin_settings.title'))

@section('content')
@php
    $groups = [
        ['access', 'user-plus', '#77adff', ['registration_open', 'manual_approval'], []],
        ['preferences', 'globe', '#b19aff', [], ['default_timezone'=>$zones, 'default_locale'=>$locales]],
        ['communications', 'mail', '#59efc2', ['reminders_email', 'reminders_telegram', 'weekly_digest'], ['default_reminder_lead'=>$leads]],
    ];
@endphp

{{-- El panel mantiene la estructura de configuracion.html. El servidor aplica solo el inventario permitido. --}}
<div class="adm-page nova-admin-overview nova-admin-users nova-admin-permissions nova-admin-settings">
    <header class="pagehead page-head">
        <div>
            <div class="adm-title">
                <h1>{{ __('admin_settings.title') }}</h1>
                <span class="adm-demo"><x-ui-icon name="flask-conical" :size="13"/>{{ __('admin_nova.platform_data') }}</span>
            </div>
            <p>{{ __('admin_settings.intro') }}</p>
        </div>
    </header>

    <form id="adm-global-settings" class="adm-stack" method="POST" action="{{ route('admin.settings.update') }}">
        @csrf @method('PUT')
        <input type="hidden" name="operation" value="save">
        <input type="hidden" name="revision" value="{{ $revision }}">
        @foreach($groups as [$group, $icon, $color, $switches, $selects])
            @if($loop->first)<div class="adm-lower">@endif
            <article class="card padded">
                <div class="adm-head">
                    <h2>{{ __('admin_settings.groups.'.$group) }}</h2>
                    <span class="adm-icon" style="--adm-color:{{ $color }}"><x-ui-icon :name="$icon" :size="18"/></span>
                </div>
                @foreach($switches as $key)
                    <div class="adm-setting">
                        <div class="adm-caption">
                            <strong id="label-{{ $key }}">{{ __('admin_settings.fields.'.$key) }}</strong>
                            <small id="hint-{{ $key }}">{{ __('admin_settings.hints.'.$key) }}</small>
                        </div>
                        <label class="adm-switch">
                            <input type="hidden" name="settings[{{ $key }}]" value="0">
                            <input type="checkbox" name="settings[{{ $key }}]" value="1" role="switch"
                                aria-labelledby="label-{{ $key }}" aria-describedby="hint-{{ $key }}" @checked($current[$key] === '1')>
                            <span aria-hidden="true"></span>
                        </label>
                    </div>
                @endforeach
                @foreach($selects as $key => $options)
                    <label class="adm-field">
                        {{ __('admin_settings.fields.'.$key) }}
                        <select name="settings[{{ $key }}]" @if($key === 'default_reminder_lead') aria-describedby="lead-hint" @endif>
                            @foreach($options as $option)
                                <option value="{{ $option }}" @selected($current[$key] === $option)>{{ match ($key) {
                                    'default_locale' => __('admin_settings.languages.'.$option),
                                    'default_reminder_lead' => trans_choice('admin_settings.days', (int) $option),
                                    default => $option,
                                } }}</option>
                            @endforeach
                        </select>
                    </label>
                    @if($key === 'default_reminder_lead')<span class="sr-only" id="lead-hint">{{ __('admin_settings.lead_hint') }}</span>@endif
                @endforeach
            </article>
            @if($loop->iteration === 2)</div>@endif
        @endforeach
        <div class="adm-form-end">
            <button type="button" class="adm-btn ghost" id="adm-settings-reset" data-dialog="adm-settings-reset-confirm" aria-haspopup="dialog">
                <x-ui-icon name="rotate-ccw" :size="17"/>{{ __('admin_settings.reset') }}
            </button>
            <button type="button" class="adm-btn primary" id="adm-settings-save" data-dialog="adm-settings-save-confirm" aria-haspopup="dialog">
                <x-ui-icon name="check" :size="17"/>{{ __('admin_settings.save') }}
            </button>
        </div>
    </form>

    @foreach(['save', 'reset'] as $operation)
        <x-nova-dialog id="adm-settings-{{ $operation }}-confirm" :title="__('admin_settings.confirm_'.$operation)">
            @if($operation === 'reset')
                <form id="adm-global-settings-reset" method="POST" action="{{ route('admin.settings.update') }}">
                    @csrf @method('PUT')
                    <input type="hidden" name="operation" value="reset">
                    <input type="hidden" name="revision" value="{{ $revision }}">
                </form>
            @endif
            <div class="adm-dialog">
                <p>{{ __('admin_settings.confirm_hints.'.$operation) }}</p>
                <div class="adm-form-end">
                    <button type="button" class="adm-btn ghost" data-close-dialog>{{ __('admin_users.cancel') }}</button>
                    <button type="submit" class="adm-btn primary" name="confirm" value="1"
                        form="{{ $operation === 'save' ? 'adm-global-settings' : 'adm-global-settings-reset' }}">
                        <x-ui-icon name="check" :size="17"/>{{ __('admin_settings.confirm_'.$operation) }}
                    </button>
                </div>
            </div>
        </x-nova-dialog>
    @endforeach
</div>
@endsection
