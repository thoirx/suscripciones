{{-- Un cambio por confirmación. El servidor comprueba de nuevo la revisión y el permiso. --}}
<x-nova-dialog id="adm-user-{{ $account->id }}" class="adm-user-modal" :title="__('admin_users.manage')">
    <form class="adm-dialog" method="POST" action="{{ route('admin.users.update', ['user'=>$account->id] + $filters) }}" data-admin-user-edit>
        @csrf @method('PATCH')
        <input type="hidden" name="expected_version" value="{{ $account->auth_version }}">
        <input type="hidden" name="action" value="">
        <input type="hidden" name="rank" value="" disabled>
        <x-admin-user-identity :account="$account" />
        <label class="adm-field">{{ __('account.rank') }}
            <select data-user-rank @disabled(! $controls['ranks'])>
                <option value="">{{ __('account.rank_'.$account->rank->value) }}</option>
                @foreach($controls['ranks'] as $rank)
                    <option value="{{ $rank->value }}">{{ __('account.rank_'.$rank->value) }}</option>
                @endforeach
            </select>
        </label>
        <label class="adm-field">{{ __('admin_users.access_status') }}
            <select data-user-access @disabled(! $controls['actions'])>
                <option value="">{{ __('account.'.$account->status->value) }}</option>
                @foreach($controls['actions'] as $action)
                    <option value="{{ $action }}">{{ __('admin_users.change_'.$action) }}</option>
                @endforeach
            </select>
        </label>
        <p data-user-summary role="status" data-rank-text="{{ __('admin_users.confirm_rank', ['role'=>':role']) }}"
            data-access-text="{{ __('admin_users.confirm_access', ['action'=>':action']) }}"
            data-default-text="{{ __('admin_users.confirm_hint') }}">{{ __('admin_users.confirm_hint') }}</p>
        <div class="adm-form-end">
            <button type="button" class="adm-btn ghost" data-close-dialog>{{ __('admin_users.cancel') }}</button>
            <button type="submit" class="adm-btn primary" disabled><x-ui-icon name="check" :size="16"/>{{ __('admin_users.save_changes') }}</button>
        </div>
    </form>
</x-nova-dialog>
