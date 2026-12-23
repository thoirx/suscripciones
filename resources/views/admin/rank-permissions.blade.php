@extends('layouts.app')

@section('title', __('account.rank_permissions'))
@section('section', __('ui.admin_users'))

@section('content')
    <h1>{{ __('account.rank_permissions') }}</h1>
    <a class="button" href="{{ route('admin.users.index') }}">{{ __('ui.admin_users') }}</a>
    <div class="panel-grid">
        @foreach($ranks as $rank)
            <x-panel :title="__('account.rank_'.$rank->value)">
                @php($current = $grants->get($rank->value, collect())->pluck('permission_code')->all())
                @if($rank->canConfigurePermissions())
                    <form method="POST" action="{{ route('admin.permissions.update', $rank) }}" class="field-stack">
                        @csrf @method('PUT')
                        <fieldset class="field-stack">
                            <legend>{{ __('account.rank_'.$rank->value) }}</legend>
                            @foreach($rank->permissions() as $permission)
                                <label>
                                    <input type="checkbox" name="permissions[]" value="{{ $permission }}" @checked(in_array($permission, $current, true))>
                                    {{ __('account.permissions.'.$permission) }}
                                </label>
                            @endforeach
                        </fieldset>
                        <button class="button button-primary" name="confirm" value="1">{{ __('account.save_permissions') }}</button>
                    </form>
                @else
                    <p>{{ __('account.permissions_fixed') }}</p>
                    @if(count($current))
                        <ul>@foreach($current as $permission)<li>{{ __('account.permissions.'.$permission) }}</li>@endforeach</ul>
                    @endif
                @endif
            </x-panel>
        @endforeach
    </div>
@endsection
