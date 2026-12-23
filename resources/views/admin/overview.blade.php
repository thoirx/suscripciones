@extends('layouts.app')

@section('title', __('ui.admin'))
@section('section', __('ui.admin'))

@section('content')
    <header class="pagehead">
        <div><h1>{{ __('fintech.panel_title') }}</h1><p>{{ __('fintech.panel_intro') }}</p></div>
        <div class="actions"><a class="bt primary" href="{{ route('admin.users.index') }}"><x-ui-icon name="users" :size="17"/>{{ __('fintech.manage_users') }}</a></div>
    </header>
    <div class="metrics">
        @foreach (['registered'=>['users','accounts','#47ebc1'],'active'=>['user-check','access_ok','#b099fc'],'pending_approval'=>['clock-3','requests','#68a5ff'],'suspended'=>['shield-alert','disabled','#ffb76d']] as $status=>[$icon,$hint,$color])
            <a class="metric m{{ $loop->index }}" style="--h:{{ $color }}" href="{{ route('admin.users.index',$loop->first ? [] : ['status'=>$status]) }}">
                @if($loop->first)<x-wave/>@endif
                <div class="metatop"><span class="ibox"><x-ui-icon :name="$icon" :size="18"/></span>{{ __('fintech.'.$status) }}</div>
                <strong>{{ $loop->first ? $counts->sum() : ($counts[$status] ?? 0) }}</strong>
                <div class="metasub">{{ __('fintech.'.$hint) }}</div>
            </a>
        @endforeach
    </div>
    <div class="split admin">
        <section class="card tabcard">
            <header class="cardhead"><h2>{{ __('fintech.waiting') }}</h2>
                <a class="more" href="{{ route('admin.users.index',['status'=>'pending_approval']) }}">{{ __('fintech.view_users') }} <x-ui-icon name="arrow-up-right" :size="14"/></a>
            </header>
            @if($pending->isEmpty())
                <x-empty-state :title="__('account.no_pending')" />
            @else
                <x-data-table class="userstable" :caption="__('fintech.waiting')">
                    <thead><tr>
                        <th>{{ __('fintech.user') }}</th><th>{{ __('v2.signed_up') }}</th><th>{{ __('account.status') }}</th><th>{{ __('account.actions') }}</th>
                    </tr></thead>
                    <tbody>
                        @foreach($pending as $account)
                            <tr>
                                <td><x-userrow :account="$account"/></td>
                                <td>{{ $account->created_at?->locale(app()->getLocale())->isoFormat('ll') }}</td>
                                <td><span class="chip paused">{{ __('account.'.$account->status->value) }}</span></td>
                                <td><details><summary class="bt soft small">{{ __('fintech.manage') }}</summary><x-account-actions :account="$account"/></details></td>
                            </tr>
                        @endforeach
                    </tbody>
                </x-data-table>
            @endif
        </section>
        <section class="card pad">
            <h2>{{ __('fintech.configure') }}</h2>
            <form method="POST" action="{{ route('admin.approval') }}" data-settings>
                @csrf @method('PATCH')
                @foreach(['registration'=>['reg_open',$open],'approval'=>['approval',$manual]] as $key=>[$label,$enabled])
                    <label class="toggle">
                        <div><b>{{ __('fintech.'.$label) }}</b></div>
                        <input type="checkbox" class="switch" data-policy="{{ $key }}" @checked($enabled) @cannot('approval-policy') disabled @endcannot>
                    </label>
                @endforeach
                <input type="hidden" name="policy"><input type="hidden" name="enabled">
            </form>
            @can('manage-catalog')
                <div class="stat"><span>{{ __('fintech.visible') }}</span><b><a class="more" href="{{ route('admin.services.index') }}">{{ $visibleCount }} / {{ $serviceCount }} <x-ui-icon name="arrow-up-right" :size="14"/></a></b></div>
            @endcan
        </section>
    </div>
    <section class="card pad spaced">
        <h2>{{ __('v2.activity') }}</h2>
            @forelse($activity as $record)
                @php($happened = \Carbon\CarbonImmutable::parse($record->created_at, 'UTC')->tz(auth()->user()->timezone)->locale(app()->getLocale()))
                <div class="uprow">
                    <span>{{ __('v2.audit_'.$record->action) }}</span>
                    <time datetime="{{ $happened->toIso8601String() }}">{{ $happened->isoFormat('LLL') }}</time>
                </div>
            @empty
                <x-empty-state :title="__('v2.no_activity')" />
            @endforelse
    </section>
@endsection
