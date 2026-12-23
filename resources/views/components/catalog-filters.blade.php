@props(['categories','query','category','admin'=>false])
@php($destination = route($admin ? 'admin.services.index' : 'catalog.index'))
<div class="card filtercard">
    <form method="get" action="{{ $destination }}" class="filters" data-live-filters>
        <label class="inputIcon"><x-ui-icon name="search" :size="17"/>
            <input id="query" type="search" autocomplete="off" name="q" value="{{ $query }}" maxlength="120" placeholder="{{ __('fintech.search') }}" aria-label="{{ __('fintech.search') }}">
        </label>
        <select id="category" name="category" aria-label="{{ __('catalog.category') }}">
            <option value="">{{ __('fintech.all_categories') }}</option>
            @foreach($categories as $row)
                @php($key = $admin ? $row->id : $row->slug)
                <option value="{{ $key }}" @selected($category == $key)>{{ $row->label() }}</option>
            @endforeach
        </select>
        <a class="bt ib" href="{{ $destination }}" aria-label="{{ __('fintech.reset') }}"><x-ui-icon name="rotate-ccw" :size="17"/></a>
    </form>
</div>
