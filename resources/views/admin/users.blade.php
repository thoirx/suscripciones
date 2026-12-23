@extends('layouts.app')

@section('title', __('ui.admin_users'))
@section('section', __('ui.admin_users'))

@section('content')
    <header class="pagehead"><div><h1>{{ __('v2.users') }}</h1><p>{{ __('v2.users_intro') }}</p></div>
    <div class="actions">
    <a class="bt soft" href="{{ route('admin.overview') }}"><x-ui-icon name="arrow-left" :size="17"/>{{ __('fintech.panel') }}</a>
    </div>
    </header>
    <section class="card tabcard">
        <form class="pad filters" data-live-filters method="GET" action="{{ route('admin.users.index') }}">
            <label class="inputIcon"><x-ui-icon name="search" :size="17"/><input type="search" name="q" value="{{ $search }}" maxlength="120" placeholder="{{ __('fintech.user_query') }}" aria-label="{{ __('fintech.user_query') }}"></label>
            <select name="status" aria-label="{{ __('account.status') }}">
                <option value="">{{ __('fintech.all_states') }}</option>
                @foreach(\App\Enums\AccountStatus::cases() as $state)
                    <option value="{{ $state->value }}" @selected($status === $state->value)>{{ __('account.'.$state->value) }}</option>
                @endforeach
            </select>
        </form>
        <div id="results" aria-live="polite">
        <x-data-table class="userstable" :caption="__('ui.admin_users')">
            <thead><tr>
                <th scope="col">{{ __('account.name') }}</th>
                <th scope="col">{{ __('account.rank') }}</th><th scope="col">{{ __('v2.signed_up') }}</th><th scope="col">{{ __('account.status') }}</th>
                <th scope="col">{{ __('account.actions') }}</th>
            </tr></thead>
            <tbody>
                @foreach($accounts as $account)
                    <tr>
                        <td><x-userrow :account="$account"/></td>
                        <td>{{ __('account.rank_'.$account->rank->value) }}</td>
                        <td>{{ $account->created_at?->locale(app()->getLocale())->isoFormat('ll') }}</td>
                        <td><span @class(['chip', 'active'=>$account->status->value==='active','cancelled'=>$account->status->restricted(),'paused'=>str_starts_with($account->status->value,'pending')])>{{ __('account.'.$account->status->value) }}</span></td>
                        <td>
                            @if (!$account->is(auth()->user()) && ($account->rank->level() < auth()->user()->rank->level() || auth()->user()->rank === \App\Enums\Rank::SysOp))
                                <details><summary class="bt soft small">{{ __('fintech.manage') }}</summary>
                                    <x-account-actions :account="$account" />
                                    @if ($account->status !== \App\Enums\AccountStatus::Banned)
                                        @can('manage-ranks')
                                            <form class="flex flex-wrap gap-2" action="{{ route('admin.users.update', $account) }}" method="POST">@csrf @method('PATCH')
                                                <label class="sr-only" for="rank-{{ $account->id }}">{{ __('account.rank') }}</label>
                                                <select id="rank-{{ $account->id }}" name="rank">
                                                    @foreach(\App\Enums\Rank::cases() as $rank)
                                                        <option value="{{ $rank->value }}" @selected($rank === $account->rank)>{{ __('account.rank_'.$rank->value) }}</option>
                                                    @endforeach
                                                </select>
                                                <button class="admin-action" name="action" value="rank">{{ __('account.save') }}</button>
                                            </form>
                                        @endcan
                                    @endif
                                </details>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </x-data-table>
        <nav class="flex gap-2" aria-label="{{ __('account.pagination') }}">
            @if ($accounts->previousPageUrl())<a class="button" href="{{ $accounts->previousPageUrl() }}">{{ __('account.previous') }}</a>@endif
            @if ($accounts->nextPageUrl())<a class="button" href="{{ $accounts->nextPageUrl() }}">{{ __('account.next') }}</a>@endif
        </nav>
        </div>
    </section>
    @canany(['approval-policy','manage-ranks'])
    <details class="card pad spaced" id="policy"><summary>{{ __('account.approval_policy') }} · {{ __('v2.permissions') }}</summary>
    @can('manage-ranks')
        <a class="button" href="{{ route('admin.permissions.index') }}">{{ __('account.rank_permissions') }}</a>
    @endcan
    @can('approval-policy')
        <x-panel :title="__('account.approval_policy')">
            <form action="{{ route('admin.approval') }}" method="POST" class="field-stack">
                @csrf @method('PATCH')
                <label for="approval">{{ __('account.approval_policy') }}</label>
                <select id="approval" name="enabled">
                    <option value="1" @selected($manual)>{{ __('account.manual') }}</option>
                    <option value="0" @selected(!$manual)>{{ __('account.automatic') }}</option>
                </select>
                <button class="button button-primary">{{ __('account.save') }}</button>
            </form>
        </x-panel>
    @endcan
    </details>
    @endcanany
@endsection
