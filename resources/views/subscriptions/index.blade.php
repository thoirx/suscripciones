@extends('layouts.app')

@section('title', __('ui.subscriptions'))
@section('section', __('ui.subscriptions'))

@section('content')
    <header class="pagehead">
        <div><h1>{{ __('fintech.mine') }}</h1><p>{{ __('fintech.mine_intro') }}</p></div>
        <div class="actions">
            <a class="bt soft export" href="{{ route('subscriptions.export',$filter) }}"><x-ui-icon name="download" :size="17"/>{{ __('v2.export') }}</a>
            <a class="bt primary" data-new-subscription href="{{ route('subscriptions.create') }}"><x-ui-icon name="plus" :size="17"/>{{ __('subscriptions.create') }}</a>
        </div>
    </header>
    @foreach($overviewGroups as $currency => $metrics)
        <x-metrics :metrics="$metrics" :currency="$currency" />
    @endforeach
    <section class="card tabcard">
        <div class="pad">
            <form method="GET" action="{{ route('subscriptions.index') }}" class="filters" data-live-filters>
                <label class="inputIcon"><x-ui-icon name="search" :size="17"/>
                    <input type="search" name="q" value="{{ $filter['q'] ?? '' }}" aria-label="{{ __('fintech.search') }}" placeholder="{{ __('fintech.search') }}">
                </label>
                <select name="category" aria-label="{{ __('catalog.category') }}" data-dimension>
                    <option value="">{{ __('fintech.all_categories') }}</option>
                    @foreach($categories as $category)
                        <option value="{{ $category->id }}" @selected((int) ($filter['category'] ?? 0) === $category->id)>{{ $category->label() }}</option>
                    @endforeach
                    <option data-link="{{ route('expense-categories.index') }}" value="manage">{{ __('subscriptions.categories') }}</option>
                </select>
                <select name="status" aria-label="{{ __('subscriptions.status') }}" data-dimension>
                    <option value="">{{ __('fintech.current') }}</option>
                    @foreach(['active','paused','cancelled','archived'] as $status)
                        <option value="{{ $status }}" @selected(($filter['status'] ?? '') === $status)>{{ __('subscriptions.'.$status) }}</option>
                    @endforeach
                    <optgroup label="{{ __('account.currency') }}">
                        <option data-currency="" value="all">{{ __('subscriptions.all') }}</option>
                        @foreach($currencies as $c)<option data-currency="{{ $c }}" value="{{ $c }}">{{ $c }}</option>@endforeach
                    </optgroup>
                </select>
                <input type="hidden" name="currency" value="{{ $filter['currency'] ?? '' }}">
                <input type="hidden" name="sort" value="{{ $filter['sort'] ?? 'recent' }}">
                <input type="hidden" name="dir" value="{{ $filter['dir'] ?? 'asc' }}">
                <a class="bt ib" href="{{ route('subscriptions.index') }}" aria-label="{{ __('fintech.reset') }}"><x-ui-icon name="rotate-ccw" :size="17"/></a>
            </form>
        </div>
        <div id="results" aria-live="polite">
    @if($items->isEmpty())
        <x-empty-state :title="__('subscriptions.empty')" />
    @else
            <x-data-table :caption="__('ui.subscriptions')" class="renewal-table subtable full">
                <thead><tr>
                    @foreach(['name'=>'calendar.service','category'=>'catalog.category','amount'=>'subscriptions.table_amount','renewal'=>'calendar.renewal','status'=>'subscriptions.table_status'] as $key=>$label)
                        @php
                            $active = ($filter['sort'] ?? null) === $key;
                            $ascending = ($filter['dir'] ?? 'asc') === 'asc';
                        @endphp
                        <th scope="col" @if($active) aria-sort="{{ $ascending ? 'ascending' : 'descending' }}" @endif>
                            <a class="inline-flex items-center gap-1" href="{{ route('subscriptions.index', array_replace($filter, ['sort'=>$key,'dir'=>$active && $ascending ? 'desc' : 'asc'])) }}">
                                {{ __($label) }}
                                <x-ui-icon :name="!$active ? 'chevrons-up-down' : ($ascending ? 'arrow-up' : 'arrow-down')" :size="13"/>
                            </a>
                        </th>
                    @endforeach
                    <th scope="col" aria-label="{{ __('v2.actions') }}"></th>
                </tr></thead>
                <tbody>
                    @foreach($items as $item)
                        <tr>
                            <td><a class="identity" href="{{ route('subscriptions.show',$item) }}">
                                <x-catalog-mark :service="$item->catalogService" :name="$item->name" :size="37" />
                                <span><b>{{ $item->name }}</b><small>{{ $item->plan }}</small></span>
                            </a></td>
                            <td class="categ"><span class="cat" style="--cat:{{ config('fintech.categories.'.$item->expenseCategory->catalog_slug, '#77ced0') }}">{{ $item->expenseCategory->label() }}</span></td>
                            <td class="price"><b>{{ \App\Support\MoneyAmount::display($item->amount_minor,$item->currency) }}</b><small><x-frequency :item="$item"/></small></td>
                            <td class="renew renewal-cell">@if($date = $renewalDates[$item->id])<time datetime="{{ $date->toDateString() }}">{{ $date->locale(app()->getLocale())->isoFormat('LL') }}</time>@else{{ __('subscriptions.'.$renewalReasons[$item->id]) }}@endif</td>
                            <td class="status"><span @class(['chip',$item->status])>{{ __('subscriptions.'.$item->status) }}</span></td>
                            <td class="tail"><x-row-options :item="$item"/></td>
                        </tr>
                    @endforeach
                </tbody>
            </x-data-table>
            <nav aria-label="{{ __('account.pagination') }}" class="tablefoot">
                <span><span data-count>{{ $items->lastItem() }}</span> / {{ $matchingCount }}</span>
                <button hidden type="button" class="bt soft small" data-more-contracts data-offset="{{ $items->firstItem()-1 }}"><x-ui-icon name="chevron-down" :size="17"/>{{ __('fintech.more') }}</button>
                @if($items->previousPageUrl())<a class="bt soft small" href="{{ $items->previousPageUrl() }}">{{ __('account.previous') }}</a>@endif
                @if($items->nextPageUrl())<a data-next-page class="bt soft small" href="{{ $items->nextPageUrl() }}"><x-ui-icon name="chevron-down" :size="17"/>{{ __('fintech.more') }}</a>@endif
            </nav>
    @endif
        </div>
    </section>
@endsection
