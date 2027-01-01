@extends('layouts.app')
@section('title', __('nova-list.subscriptions_title'))
@section('section', __('ui.subscriptions'))

@section('content')
    @php
        // Los enlaces conservan la consulta activa y comienzan una página nueva al cambiar filtros u orden.
        $columns = ['name'=>'calendar.service', 'category'=>'catalog.category', 'amount'=>'subscriptions.table_amount',
            'renewal'=>'calendar.renewal', 'status'=>'subscriptions.table_status'];
        $sort = $filter['sort'] ?? 'recent';
        $dir = $filter['dir'] ?? ($sort === 'recent' ? 'desc' : 'asc');
        $view = $filter['view'] ?? 'list';
        $status = $filter['status'] ?? '';
        $link = fn ($changes = []) => route('subscriptions.index', array_filter(array_replace($filter, $changes),
            fn ($value) => $value !== null && $value !== ''));
        $toggle = $view === 'grid' ? 'list' : 'grid';
        $sortDirection = $dir === 'asc' ? 'descending' : 'ascending';
    @endphp
    <div class="sub-root" data-sub-page="suscripciones">
        <header class="pagehead page-head">
            <div><h1>{{ __('nova-list.subscriptions_title') }}</h1><p>{{ __('nova-list.subscriptions_intro') }}</p></div>
            <div class="row sub-cta">
                <a class="btn export" @if($items->total()) href="{{ route('subscriptions.export', $filter) }}" @else aria-disabled="true" tabindex="-1" @endif><x-ui-icon name="download" :size="17" />{{ __('v2.export') }}</a>
                <a class="btn primary" data-new-subscription href="{{ route('subscriptions.create') }}"><x-ui-icon name="plus" :size="18" />{{ __('subscriptions.create') }}</a>
            </div>
        </header>
        <section class="card sub-ledger" aria-label="{{ __('ui.subscriptions') }}">
            <div class="sub-tabs-line">
                <nav class="sub-tabs" aria-label="{{ __('nova-list.filter_status') }}" data-list-state>
                    @foreach ([''=>'all','active'=>'active','paused'=>'paused','cancelled'=>'cancelled','archived'=>'archived'] as $value => $label)
                        @continue($value === 'archived' && !$counts->get('archived') && $status !== 'archived')
                        <a href="{{ $link(['status'=>$value]) }}" @if($status === $value) aria-current="true" @endif>
                            {{ __('nova-list.'.$label) }}<span>{{ $value === '' ? $counts->except('archived')->sum() : $counts->get($value, 0) }}</span>
                        </a>
                    @endforeach
                </nav>
                <nav class="sub-switch" aria-label="{{ __('nova-list.view_mode') }}" data-list-state>
                    @foreach (['list'=>'list','grid'=>'layout-grid'] as $mode => $icon)
                        <a class="icon-btn sub-icon" href="{{ $link(['view'=>$mode, 'page'=>$items->currentPage()]) }}"
                            aria-label="{{ __('nova-list.'.($mode === 'list' ? 'table' : 'grid')) }}" @if($mode === $view) aria-current="true" @endif><x-ui-icon :name="$icon" :size="17" /></a>
                    @endforeach
                </nav>
            </div>
            <form id="sub-filters" class="sub-filters" method="GET" action="{{ route('subscriptions.index') }}" data-live-filters>
                @foreach (['status', 'sort', 'dir', 'view', 'month'] as $key)
                    @if (isset($filter[$key]))<input type="hidden" name="{{ $key }}" value="{{ $filter[$key] }}">@endif
                @endforeach
                <label class="sub-search"><x-ui-icon name="search" :size="18" />
                    <input type="search" name="q" value="{{ $filter['q'] ?? '' }}" maxlength="120" autocomplete="off" placeholder="{{ __('nova-list.search_plan') }}" aria-label="{{ __('nova-list.search_plan') }}">
                </label>
                <select name="category" aria-label="{{ __('catalog.category') }}">
                    <option value="">{{ __('nova-list.categories') }}</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}" @selected((int) ($filter['category'] ?? 0) === $category->id)>{{ $category->label() }}</option>
                    @endforeach
                    <option data-link="{{ route('expense-categories.index') }}" value="manage">{{ __('subscriptions.categories') }}</option>
                </select>
                <select name="cycle" aria-label="{{ __('nova-list.billing') }}">
                    <option value="">{{ __('nova-list.billing') }}</option>
                    @foreach ($cycles as $cycle)
                        <option value="{{ $cycle }}" @selected(($filter['cycle'] ?? '') === $cycle)>{{ __('nova-list.'.$cycle) }}</option>
                    @endforeach
                </select>
                @if ($currencies->count() > 1 || isset($filter['currency']))
                    <select name="currency" aria-label="{{ __('account.currency') }}">
                        <option value="">{{ __('nova-list.currencies') }}</option>
                        @foreach ($currencies->push($filter['currency'] ?? null)->filter()->unique() as $currency)
                            <option value="{{ $currency }}" @selected(($filter['currency'] ?? '') === $currency)>{{ $currency }}</option>
                        @endforeach
                    </select>
                @endif
                <a class="icon-btn sub-icon" href="{{ route('subscriptions.index') }}" aria-label="{{ __('fintech.reset') }}"><x-ui-icon name="rotate-ccw" :size="17" /></a>
                <noscript><button type="submit" class="btn">{{ __('nova-list.apply') }}</button></noscript>
            </form>
            <div id="results" aria-live="polite">
                @if (isset($filter['month']))
                    <div class="sub-month-filter"><a class="btn small" href="{{ $link(['month'=>null]) }}"><x-ui-icon name="calendar-days" :size="15" />
                        {{ __('nova-list.due_in', ['month'=>\Carbon\CarbonImmutable::parse($filter['month'].'-01')->locale(app()->getLocale())->isoFormat('MMMM YYYY')]) }}
                        <x-ui-icon name="x" :size="15" /><span class="sub-sr">{{ __('nova-list.remove_month') }}</span></a></div>
                @endif
                @if ($items->total())
                    <div class="sub-{{ $view }}">
                        <div class="sub-sort-panel">
                            <a class="icon-btn sub-icon" href="{{ $link(['view'=>$toggle, 'page'=>$items->currentPage()]) }}"
                                aria-label="{{ __('nova-list.'.($toggle === 'grid' ? 'grid' : 'table')) }}"><x-ui-icon :name="$toggle === 'grid' ? 'layout-grid' : 'list'" :size="17" /></a>
                            <label>{{ __('subscriptions.sort') }}
                                <select data-route-select aria-label="{{ __('subscriptions.sort') }}">
                                    @foreach (['recent'=>'subscriptions.sort_recent'] + $columns as $key => $label)
                                        <option value="{{ $link(['sort'=>$key, 'dir'=>$key === 'recent' ? 'desc' : 'asc']) }}" @selected($sort === $key)>{{ __($label) }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <a class="icon-btn sub-icon" href="{{ $link(['dir'=>$dir === 'asc' ? 'desc' : 'asc']) }}" aria-label="{{ __('nova-list.'.$sortDirection) }}"><x-ui-icon :name="$dir === 'asc' ? 'arrow-up' : 'arrow-down'" :size="17" /></a>
                        </div>
                        @if ($view === 'grid')
                            <div class="sub-cards">
                                @foreach ($items as $item)
                                    <article class="sub-item-card" data-subscription="{{ $item->id }}">
                                        <div class="row between">@include('subscriptions.list-identity', ['size'=>44])<x-row-options :item="$item" /></div>
                                        <div class="row between sub-item-amt"><b>{{ \App\Support\MoneyAmount::display($item->amount_minor, $item->currency) }}</b><span class="sub-status sub-{{ $item->status }}">{{ __('subscriptions.'.$item->status) }}</span></div>
                                        <div class="row between sub-item-foot"><span><x-frequency :item="$item" /></span>
                                            @if ($date = $renewalDates[$item->id])<span><x-ui-icon name="calendar-days" :size="15" /><time datetime="{{ $date->toDateString() }}">{{ $date->locale(app()->getLocale())->isoFormat('ll') }}</time></span>@endif
                                        </div>
                                    </article>
                                @endforeach
                            </div>
                        @else
                            <table class="sub-table" role="table">
                                <caption class="sub-sr">{{ __('ui.subscriptions') }}</caption>
                                <thead role="rowgroup"><tr role="row">
                                    @foreach ($columns as $key => $label)
                                        <th scope="col" role="columnheader" @if($sort === $key) aria-sort="{{ $dir === 'asc' ? 'ascending' : 'descending' }}" @endif>
                                            <a href="{{ $link(['sort'=>$key, 'dir'=>$sort === $key && $dir === 'asc' ? 'desc' : 'asc']) }}">{{ __($label) }}
                                                <x-ui-icon :name="$sort !== $key ? 'chevrons-up-down' : ($dir === 'asc' ? 'arrow-up' : 'arrow-down')" :size="14" /></a>
                                        </th>
                                    @endforeach
                                    <th scope="col" role="columnheader"><span class="sub-sr">{{ __('v2.actions') }}</span></th>
                                </tr></thead>
                                <tbody role="rowgroup">
                                    @foreach ($items as $item)
                                        @php
                                            $amount = \App\Support\MoneyAmount::display($item->amount_minor, $item->currency);
                                            [$monthly, $yearly] = $equivalents[$item->id];
                                            $date = $renewalDates[$item->id];
                                            $color = config('fintech.categories.'.$item->expenseCategory->catalog_slug, '#77ced0');
                                        @endphp
                                        <tr role="row" data-subscription="{{ $item->id }}">
                                            <td role="cell">@include('subscriptions.list-identity', ['size'=>40])</td>
                                            <td role="cell"><span class="sub-cat" style="--sub-category:{{ $color }}">{{ $item->expenseCategory->label() }}</span></td>
                                            <td role="cell" class="sub-amount">
                                                <button type="button" class="sub-period" data-nova-cost aria-expanded="false" aria-controls="cost-{{ $item->id }}"
                                                    aria-label="{{ $item->name }} · {{ $amount }} · {{ __('nova-list.monthly_cost') }} {{ $monthly }} · {{ __('nova-list.yearly_cost') }} {{ $yearly }}">
                                                    <strong>{{ $amount }}</strong><small><x-frequency :item="$item" /></small>
                                                    <span class="sub-cost-tip" id="cost-{{ $item->id }}" aria-hidden="true"><span>{{ __('nova-list.monthly_cost') }}<b>{{ $monthly }}</b></span><span>{{ __('nova-list.yearly_cost') }}<b>{{ $yearly }}</b></span></span>
                                                </button>
                                            </td>
                                            <td role="cell" class="sub-date">
                                                @if ($date)
                                                    <time datetime="{{ $date->toDateString() }}">{{ $date->locale(app()->getLocale())->isoFormat('ll') }}</time>
                                                    <small @class(['sub-soon' => $date->gte($today) && $date->lte($today->addDays(3))])>{{ $date->locale(app()->getLocale())->diffForHumans($today, \Carbon\CarbonInterface::DIFF_RELATIVE_TO_NOW) }}</small>
                                                @else
                                                    <span class="muted" title="{{ __('subscriptions.'.$renewalReasons[$item->id]) }}">{{ $item->status === 'active' ? __('nova-list.manual') : '—' }}<span class="sub-sr"> {{ __('subscriptions.'.$renewalReasons[$item->id]) }}</span></span>
                                                @endif
                                            </td>
                                            <td role="cell"><span class="sub-status sub-{{ $item->status }}">{{ __('subscriptions.'.$item->status) }}</span></td>
                                            <td role="cell"><div class="row sub-table-actions">
                                                <a class="icon-btn sub-edit-link" href="{{ route('subscriptions.edit', $item) }}" aria-label="{{ __('subscriptions.edit') }} · {{ $item->name }}"><x-ui-icon name="pencil" :size="16" /></a>
                                                <x-row-options :item="$item" />
                                            </div></td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @endif
                    </div>
                    <div class="sub-pager">
                        <span role="status">{{ __('nova-list.range', ['first'=>$items->firstItem(), 'last'=>$items->lastItem(), 'total'=>$items->total()]) }}</span>
                        @if ($items->lastPage() > 1)
                            <nav class="row sub-navs" aria-label="{{ __('account.pagination') }}">
                                @if ($items->previousPageUrl())<a class="icon-btn sub-icon" href="{{ $items->previousPageUrl() }}" aria-label="{{ __('nova-list.previous') }}"><x-ui-icon name="chevron-left" :size="17" /></a>
                                @else <button class="icon-btn sub-icon" type="button" disabled aria-label="{{ __('nova-list.previous') }}"><x-ui-icon name="chevron-left" :size="17" /></button>@endif
                                <span>{{ $items->currentPage() }} / {{ $items->lastPage() }}</span>
                                @if ($items->nextPageUrl())<a class="icon-btn sub-icon" href="{{ $items->nextPageUrl() }}" aria-label="{{ __('nova-list.next') }}"><x-ui-icon name="chevron-right" :size="17" /></a>
                                @else <button class="icon-btn sub-icon" type="button" disabled aria-label="{{ __('nova-list.next') }}"><x-ui-icon name="chevron-right" :size="17" /></button>@endif
                            </nav>
                        @endif
                    </div>
                @else
                    <div class="sub-empty">
                        <div><x-ui-icon name="search" :size="28" /></div>
                        <h2>{{ __($counts->sum() ? 'nova-list.no_matches' : 'nova-list.empty') }}</h2>
                        <p>{{ __($counts->sum() ? 'nova-list.try_again' : 'nova-list.add_first') }}</p>
                        <a class="btn" href="{{ route($counts->sum() ? 'subscriptions.index' : 'subscriptions.create') }}">{{ __($counts->sum() ? 'nova-list.clear' : 'subscriptions.create') }}</a>
                    </div>
                @endif
            </div>
        </section>
    </div>
@endsection
