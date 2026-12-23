@props(['action','category'=>null])
<form action="{{ $action }}" method="POST" class="field-stack">
    @csrf @if($category) @method('PATCH') @endif
    <label>{{ __('catalog.slug') }}<input class="block" name="slug" value="{{ $category?->slug }}" maxlength="80" @readonly($category !== null) required></label>
    <label>{{ __('catalog.name_es') }}<input class="block" name="name_es" value="{{ $category?->name_es }}" maxlength="120" required></label>
    <label>{{ __('catalog.name_en') }}<input class="block" name="name_en" value="{{ $category?->name_en }}" maxlength="120" required></label>
    <label>{{ __('catalog.order') }}<input class="block" type="number" min="0" max="65535" name="sort_order" value="{{ $category?->sort_order ?? 0 }}" required></label>
    <input type="hidden" name="active" value="0">
    <label><input type="checkbox" name="active" value="1" @checked($category?->active ?? true)> {{ __('catalog.enabled') }}</label>
    <button class="button button-primary">{{ __('account.save') }}</button>
</form>
