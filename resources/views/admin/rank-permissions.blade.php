@extends('layouts.app')

@section('title', __('admin_permissions.title'))
@section('section', __('v2.permissions'))

@section('content')
{{-- La matriz usa los rangos y concesiones de Laravel. Los permisos fijos conservan su estado visible. --}}
<div class="adm-page nova-admin-overview nova-admin-users nova-admin-permissions">
    <header class="pagehead page-head">
        <div>
            <div class="adm-title">
                <h1>{{ __('admin_permissions.title') }}</h1>
                <span class="adm-demo"><x-ui-icon name="flask-conical" :size="13"/>{{ __('admin_nova.platform_data') }}</span>
            </div>
            <p>{{ __('admin_permissions.intro') }}</p>
        </div>
    </header>

    <form id="adm-grants" class="card" method="POST" action="{{ route('admin.permissions.matrix.update') }}"
        @if(session('rank_permissions_saved')) data-permissions-saved @endif>
        @csrf @method('PUT')
        <input type="hidden" name="revision" value="{{ $revision }}">
        <div class="adm-toolbar">
            <span class="adm-icon" style="--adm-color:#b19aff"><x-ui-icon name="shield-check" :size="20"/></span>
            <span class="adm-caption"><strong>{{ __('admin_permissions.matrix') }}</strong><small>{{ __('admin_permissions.sysop') }}</small></span>
        </div>

        <label class="adm-role-mobile">
            {{ __('account.rank') }}
            <select data-adm-field="tab" aria-controls="adm-permissions-table">
                @foreach($ranks as $rank)
                    <option value="{{ $loop->index }}">{{ __('account.rank_'.$rank->value) }}</option>
                @endforeach
            </select>
        </label>

        <div class="adm-scroll">
            <table id="adm-permissions-table" class="adm-table adm-grants">
                <caption class="sr-only">{{ __('admin_permissions.matrix') }}</caption>
                <thead>
                    <tr>
                        <th scope="col">{{ __('admin_permissions.permission') }}</th>
                        @foreach($ranks as $rank)
                            <th scope="col">{{ __('account.rank_'.$rank->value) }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach($rows as $permission)
                        @php
                            $label = __('admin_permissions.rows.'.$permission);
                        @endphp
                        <tr data-permission="{{ $permission }}">
                            <th scope="row">{{ $label }}</th>
                            @foreach($ranks as $rank)
                                @php
                                    $inRank = in_array($permission, $rank->permissions(), true);
                                    $editable = $rank->canConfigurePermissions() && $inRank;
                                    $allowed = in_array($permission, $fixedPersonal, true)
                                        || ($inRank && in_array($permission, $grants[$rank->value] ?? [], true));
                                    // La lectura de auditoría se deriva del permiso de gestión de un SysOp.
                                    $auditRow = $permission === 'audit-operations';
                                    $allowed = $allowed || ($auditRow && $auditAllowed && $rank === \App\Enums\Rank::SysOp);
                                    $roleName = __('account.rank_'.$rank->value);
                                    $cellLabel = $roleName.' · '.$label;
                                    if (! $auditRow && ! in_array($permission, $fixedPersonal, true) && ! in_array($permission, $knownPermissions, true)) {
                                        $cellLabel .= ' · '.__('admin_permissions.unavailable');
                                    }
                                @endphp
                                <td data-rank="{{ $rank->value }}">
                                    <label class="adm-switch">
                                        <input type="checkbox" role="switch" aria-label="{{ $cellLabel }}"
                                            @if($editable) name="permissions[{{ $rank->value }}][]" value="{{ $permission }}" @endif
                                            @checked($allowed) @disabled(!$editable)>
                                        <span aria-hidden="true"></span>
                                    </label>
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="adm-actions">
            <button type="reset" class="adm-btn ghost" data-adm-action="undo-grants">
                <x-ui-icon name="undo-2" :size="17"/>{{ __('admin_permissions.discard') }}
            </button>
            <button type="button" class="adm-btn primary" data-dialog="adm-permissions-confirm" aria-haspopup="dialog">
                <x-ui-icon name="check" :size="17"/>{{ __('account.save_permissions') }}
            </button>
        </div>
    </form>

    <x-nova-dialog id="adm-permissions-confirm" :title="__('admin_permissions.confirm_title')">
        <div class="adm-dialog">
            <p>{{ __('admin_permissions.confirm_text') }}</p>
            <ul data-permission-changes
                data-enabled="{{ __('admin_permissions.enabled') }}"
                data-disabled="{{ __('admin_permissions.disabled') }}"
                data-unchanged="{{ __('admin_permissions.unchanged') }}"></ul>
            <div class="adm-form-end">
                <button type="button" data-close-dialog class="adm-btn ghost">{{ __('admin_users.cancel') }}</button>
                <button type="submit" form="adm-grants" name="confirm" value="1" class="adm-btn primary">
                    <x-ui-icon name="check" :size="17"/>{{ __('admin_permissions.confirm') }}
                </button>
            </div>
        </div>
    </x-nova-dialog>
</div>
@endsection
