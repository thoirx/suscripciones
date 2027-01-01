@props(['account'])

@if (!$account->is(auth()->user()) && ($account->rank->level() < auth()->user()->rank->level() || auth()->user()->rank === \App\Enums\Rank::SysOp))
    @php
        $actions = match ($account->status) {
            \App\Enums\AccountStatus::Approval => ['approve', 'suspend'],
            \App\Enums\AccountStatus::Suspended => ['restore', 'ban'],
            \App\Enums\AccountStatus::Banned => [],
            default => ['suspend'],
        };
    @endphp
    @foreach ($actions as $action)
        @can($action === 'approve' ? 'approve-users' : 'suspend-users')
            <form action="{{ route('admin.users.update', $account) }}" method="POST">
                @csrf @method('PATCH')
                {{-- Confirma la versión que se renderizó junto a esta acción. --}}
                <input type="hidden" name="expected_version" value="{{ $account->auth_version }}">
                <button class="admin-action" name="action" value="{{ $action }}">{{ __('account.'.$action) }}</button>
            </form>
        @endcan
    @endforeach
@endif
