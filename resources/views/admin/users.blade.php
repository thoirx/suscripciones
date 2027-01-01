@extends('layouts.app')
@section('title', __('admin_users.title'))
@section('section', __('ui.admin_users'))

@section('content')
@php
    use \App\Enums\AccountStatus;
    use \App\Enums\Rank;

    $locale = app()->getLocale();
    $format = fn (int $number) => number_format($number, 0, '', $locale === 'es' ? '.' : ',');
    $stats = [
        ['users', $counts->sum(), 'accounts', '#77adff'],
        ['user-check', $counts[AccountStatus::Active->value] ?? 0, 'active', '#59efc2'],
        ['clock-3', ($counts[AccountStatus::Approval->value] ?? 0) + ($counts[AccountStatus::Verification->value] ?? 0), 'pending', '#ffbd75'],
        ['user-x', $counts[AccountStatus::Suspended->value] ?? 0, 'suspended', '#ff8394'],
    ];
    $pending = route('admin.users.index', ['status'=>AccountStatus::Approval->value]);
@endphp

{{-- La vista conserva la cabecera, los cuatro resúmenes, el buscador y la tabla del original. --}}
<div class="adm-page nova-admin-overview nova-admin-users" data-admin-users>
    <header class="pagehead page-head">
        <div>
            <div class="adm-title"><h1 id="admin-users-title" tabindex="-1">{{ __('admin_users.title') }}</h1><span class="adm-demo"><x-ui-icon name="flask-conical" :size="13"/>{{ __('admin_nova.platform_data') }}</span></div>
            <p>{{ __('admin_users.intro') }}</p>
        </div>
        <div class="adm-controls">
            @can('manage-ranks')
                <a class="adm-btn" href="{{ route('admin.permissions.index') }}"><x-ui-icon name="shield-check" :size="17"/>{{ __('admin_nova.permissions') }}</a>
            @endcan
            <a class="adm-btn primary" href="{{ $pending }}"><x-ui-icon name="user-check" :size="17"/>{{ __('admin_users.view_pending') }}</a>
        </div>
    </header>
    <div class="adm-stack">
        <div class="adm-summary">
            @foreach($stats as [$icon, $count, $title, $color])
                <div class="card">
                    <span class="adm-icon" style="--adm-color:{{ $color }}"><x-ui-icon :name="$icon" :size="21"/></span>
                    <div class="adm-caption"><strong>{{ $format($count) }}</strong><small>{{ __('admin_users.'.$title) }}</small></div>
                </div>
            @endforeach
        </div>
        <article class="card">
            <form class="adm-toolbar" method="GET" action="{{ route('admin.users.index') }}" data-live-filters>
                <label class="adm-search">
                    <x-ui-icon name="search" :size="17"/>
                    <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="120"
                        placeholder="{{ __('admin_users.search') }}" aria-label="{{ __('admin_users.search') }}">
                </label>
                <select name="status" aria-label="{{ __('admin_users.all_states') }}">
                    <option value="">{{ __('admin_users.all_states') }}</option>
                    @foreach(AccountStatus::cases() as $state)
                        <option value="{{ $state->value }}" @selected(($filters['status'] ?? '') === $state->value)>{{ __('account.'.$state->value) }}</option>
                    @endforeach
                </select>
                <select name="rank" aria-label="{{ __('admin_users.all_ranks') }}">
                    <option value="">{{ __('admin_users.all_ranks') }}</option>
                    @foreach(Rank::cases() as $rank)
                        <option value="{{ $rank->value }}" @selected(($filters['rank'] ?? '') === $rank->value)>{{ __('account.rank_'.$rank->value) }}</option>
                    @endforeach
                </select>
                <a class="adm-btn adm-more" href="{{ route('admin.users.index') }}" aria-label="{{ __('admin_users.reset') }}" title="{{ __('admin_users.reset') }}"><x-ui-icon name="rotate-ccw" :size="17"/></a>
                <noscript><button class="adm-btn" type="submit">{{ __('admin_nova.apply') }}</button></noscript>
            </form>

            <div id="results" aria-live="polite">
                @if($accounts->isNotEmpty())
                    <div class="adm-scroll">
                        <table class="adm-table adm-list adm-user-list" role="table">
                            <caption class="sr-only">{{ __('admin_users.title') }}</caption>
                            <thead role="rowgroup">
                                <tr role="row">
                                    <th scope="col">{{ __('admin_users.user') }}</th><th scope="col">{{ __('account.rank') }}</th>
                                    <th scope="col">{{ __('account.status') }}</th><th scope="col">{{ __('admin_users.joined') }}</th><th scope="col">{{ __('admin_users.action') }}</th>
                                </tr>
                            </thead>
                            <tbody role="rowgroup">
                                @foreach($accounts as $account)
                                    @php
                                        $controls = $options[$account->id];
                                        $canAct = $controls['actions'] || $controls['ranks'];
                                        $review = $account->status === AccountStatus::Approval;
                                        $colors = ['user'=>'#77adff', 'premium'=>'#55cdef', 'moderator'=>'#b19aff', 'administrator'=>'#ffbd75', 'sysop'=>'#ff8394'];
                                        $tone = $account->status === AccountStatus::Active ? 'good' : ($account->status->restricted() ? 'bad' : 'warn');
                                    @endphp
                                    <tr role="row">
                                        <td role="cell"><x-admin-user-identity :account="$account" /></td>
                                        <td role="cell"><span class="adm-role"><i class="adm-dot" style="--adm-color:{{ $colors[$account->rank->value] }}"></i>{{ __('account.rank_'.$account->rank->value) }}</span></td>
                                        <td role="cell"><span class="badge {{ $tone }}" title="{{ __('account.'.$account->status->value) }}">{{ __('admin_users.states.'.$account->status->value) }}</span></td>
                                        <td role="cell"><time datetime="{{ $account->created_at?->toDateString() }}">{{ str_replace('.', '', $account->created_at?->locale($locale)->isoFormat($locale === 'es' ? 'D MMM YYYY' : 'MMM D YYYY') ?? '') }}</time></td>
                                        <td role="cell">
                                            @if($canAct)
                                                <button class="adm-btn small" type="button" data-dialog="adm-user-{{ $account->id }}" aria-haspopup="dialog"
                                                    aria-controls="adm-user-{{ $account->id }}" aria-label="{{ __('admin_users.'.($review ? 'review_name' : 'edit_name'), ['name'=>$account->name]) }}">
                                                    <x-ui-icon :name="$review ? 'user-check' : 'pencil'" :size="16"/>{{ __('admin_users.'.($review ? 'review' : 'edit')) }}
                                                </button>
                                            @else
                                                <span class="adm-readonly" aria-label="{{ __('admin_users.readonly') }}">—</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <div class="adm-empty" role="status"><x-ui-icon name="search" :size="23"/><p>{{ __('admin_users.no_results') }}</p></div>
                @endif
                <nav class="adm-pagination" aria-label="{{ __('account.pagination') }}">
                    <span>{{ __('admin_users.page_count', ['first'=>$format($accounts->firstItem() ?? 0), 'last'=>$format($accounts->lastItem() ?? 0), 'total'=>$format($accounts->total())]) }}</span>
                    @if($accounts->hasPages())
                        <div>
                            @if($accounts->previousPageUrl())
                                <a class="adm-btn small" rel="prev" href="{{ $accounts->previousPageUrl() }}"><x-ui-icon name="chevron-left" :size="15"/>{{ __('account.previous') }}</a>
                            @else
                                <span class="adm-btn small" aria-disabled="true"><x-ui-icon name="chevron-left" :size="15"/>{{ __('account.previous') }}</span>
                            @endif
                            @if($accounts->nextPageUrl())
                                <a class="adm-btn small" rel="next" href="{{ $accounts->nextPageUrl() }}"><x-ui-icon name="chevron-right" :size="15"/>{{ __('account.next') }}</a>
                            @else
                                <span class="adm-btn small" aria-disabled="true"><x-ui-icon name="chevron-right" :size="15"/>{{ __('account.next') }}</span>
                            @endif
                        </div>
                    @endif
                </nav>
                @foreach($accounts as $account)
                    @php($controls = $options[$account->id])
                    @if($controls['actions'] || $controls['ranks'])
                        @include('admin.user-management-dialog')
                    @endif
                @endforeach
            </div>
        </article>
    </div>

    @if (session()->has('admin_user_focus'))
        <span hidden data-admin-focus="{{ (int) session('admin_user_focus') }}"></span>
    @endif
</div>
@endsection
