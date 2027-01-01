@extends('layouts.app')

@section('title', __('admin_audit.title'))
@section('section', __('admin_audit.title'))

@section('content')
@php
    $locale = app()->getLocale();
    $format = fn (int $number) => number_format($number, 0, '', $locale === 'es' ? '.' : ',');
    $appearance = [
        'access'=>['user','#59efc2'], 'security'=>['shield-check','#77adff'],
        'operations'=>['list-checks','#b19aff'], 'catalog'=>['shapes','#ffbd75'],
        'configuration'=>['settings-2','#55cdef'], 'users'=>['users','#ff8394'], 'permissions'=>['key-round','#59efc2'],
    ];
@endphp

{{-- El historial y sus diálogos reciben la proyección minimizada, sin IDs ni datos de cuenta. --}}
<div class="adm-page nova-admin-overview nova-admin-users nova-admin-audit">
    <header class="pagehead page-head">
        <div>
            <div class="adm-title"><h1>{{ __('admin_audit.title') }}</h1><span class="adm-demo"><x-ui-icon name="flask-conical" :size="13"/>{{ __('admin_nova.platform_data') }}</span></div>
            <p>{{ __('admin_audit.intro') }}</p>
        </div>
        <div class="adm-controls">
            <a class="adm-btn primary export" href="{{ route('admin.audit.export', $filters) }}">
                <x-ui-icon name="download" :size="17"/>{{ __('admin_audit.export') }}
            </a>
        </div>
    </header>

    <article class="card">
        <form class="adm-toolbar" method="GET" action="{{ route('admin.audit.index') }}" data-live-filters>
            <label class="adm-search">
                <x-ui-icon name="search" :size="17"/>
                <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="120"
                    placeholder="{{ __('admin_audit.search') }}" aria-label="{{ __('admin_audit.search') }}">
            </label>
            <select name="type" aria-label="{{ __('admin_audit.all_types') }}">
                <option value="">{{ __('admin_audit.all_types') }}</option>
                @foreach($types as $type)
                    <option value="{{ $type }}" @selected(($filters['type'] ?? null) === $type)>{{ __('admin_audit.types.'.$type) }}</option>
                @endforeach
            </select>
            <a class="adm-btn adm-more" href="{{ route('admin.audit.index') }}" aria-label="{{ __('admin_users.reset') }}" title="{{ __('admin_users.reset') }}"><x-ui-icon name="rotate-ccw" :size="17"/></a>
            <noscript><button class="adm-btn" type="submit">{{ __('admin_nova.apply') }}</button></noscript>
        </form>

        <div id="results" aria-live="polite">
            @if($events->isNotEmpty())
                <div class="adm-scroll" tabindex="0" role="region" aria-label="{{ __('admin_audit.title') }}">
                    <table class="adm-table adm-list adm-audit-list" role="table">
                        <caption class="sr-only">{{ __('admin_audit.title') }}</caption>
                        <thead role="rowgroup">
                            <tr role="row">
                                <th scope="col">{{ __('admin_audit.event') }}</th>
                                <th scope="col">{{ __('admin_audit.type') }}</th>
                                <th scope="col">{{ __('admin_audit.actor') }}</th>
                                <th scope="col">{{ __('admin_audit.time') }}</th>
                                <th scope="col">{{ __('admin_audit.detail') }}</th>
                            </tr>
                        </thead>
                        <tbody role="rowgroup">
                            @foreach($events as $event)
                                @php
                                    [$icon, $color] = $appearance[$event['type']];
                                    $localDate = $event['date']->setTimezone(auth()->user()->timezone)->locale($locale);
                                @endphp
                                <tr role="row">
                                    <td role="cell">
                                        <span class="adm-person"><span class="adm-icon" style="--adm-color:{{ $color }}"><x-ui-icon :name="$icon" :size="18"/></span><b>{{ $event['title'] }}</b></span>
                                    </td>
                                    <td role="cell">{{ __('admin_audit.types.'.$event['type']) }}</td>
                                    <td role="cell">{{ $event['actor'] }}</td>
                                    <td role="cell"><time datetime="{{ $event['date']->toIso8601ZuluString() }}">{{ $localDate->isoFormat('D MMM · HH:mm') }}</time></td>
                                    <td role="cell">
                                        <button class="adm-btn adm-audit-detail" type="button" data-dialog="adm-audit-event-{{ $loop->index }}"
                                            aria-haspopup="dialog" aria-controls="adm-audit-event-{{ $loop->index }}"
                                            aria-label="{{ __('admin_audit.details_of', ['event'=>$event['title']]) }}"><x-ui-icon name="chevron-right" :size="16"/></button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <nav class="adm-pagination" aria-label="{{ __('account.pagination') }}">
                    <span>{{ __('admin_users.page_count', ['first'=>$format($events->firstItem()), 'last'=>$format($events->lastItem()), 'total'=>$format($events->total())]) }}</span>
                    @if($events->hasPages())
                        <div>
                            @if($events->previousPageUrl())
                                <a class="adm-btn small" rel="prev" href="{{ $events->previousPageUrl() }}"><x-ui-icon name="chevron-left" :size="15"/>{{ __('account.previous') }}</a>
                            @else
                                <span class="adm-btn small" aria-disabled="true"><x-ui-icon name="chevron-left" :size="15"/>{{ __('account.previous') }}</span>
                            @endif
                            @if($events->nextPageUrl())
                                <a class="adm-btn small" rel="next" href="{{ $events->nextPageUrl() }}"><x-ui-icon name="chevron-right" :size="15"/>{{ __('account.next') }}</a>
                            @else
                                <span class="adm-btn small" aria-disabled="true"><x-ui-icon name="chevron-right" :size="15"/>{{ __('account.next') }}</span>
                            @endif
                        </div>
                    @endif
                </nav>
                @foreach($events as $event)
                    <x-nova-dialog id="adm-audit-event-{{ $loop->index }}" :title="$event['title']">
                        <div class="adm-dialog">
                            <dl class="adm-audit-facts">
                                <div><dt>{{ __('admin_audit.type') }}</dt><dd>{{ __('admin_audit.types.'.$event['type']) }}</dd></div>
                                <div><dt>{{ __('admin_audit.actor') }}</dt><dd>{{ $event['actor'] }}</dd></div>
                                <div><dt>{{ __('admin_audit.time') }}</dt><dd><time datetime="{{ $event['date']->toIso8601ZuluString() }}">{{ $event['date']->setTimezone(auth()->user()->timezone)->locale($locale)->isoFormat('L · LT') }}</time></dd></div>
                                <div><dt>{{ __('admin_audit.result') }}</dt><dd>{{ $event['result'] }}</dd></div>
                            </dl>
                        </div>
                    </x-nova-dialog>
                @endforeach
            @else
                <div class="adm-empty" role="status"><x-ui-icon name="search" :size="23"/><p>{{ __('admin_audit.empty') }}</p></div>
            @endif
        </div>
    </article>
</div>
@endsection
