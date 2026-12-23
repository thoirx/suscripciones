@props(['action','categories','service'=>null])
<form action="{{ $action }}" method="POST" class="field-stack">
    @csrf @if($service) @method('PATCH') @endif
    <label>{{ __('catalog.slug') }}<input class="block" name="slug" value="{{ $service?->slug }}" maxlength="80" @readonly($service !== null) required></label>
    <label>{{ __('account.name') }}<input class="block" name="name" value="{{ $service?->name }}" maxlength="160" required></label>
    <label>{{ __('catalog.category') }}
        <select class="block" name="catalog_category_id" required>
            @foreach($categories as $category)
                <option value="{{ $category->id }}" @selected($service?->catalog_category_id === $category->id)>{{ $category->label() }}</option>
            @endforeach
        </select>
    </label>
    <input type="hidden" name="active" value="0">
    <label><input type="checkbox" name="active" value="1" @checked($service?->active ?? true)> {{ __('catalog.enabled') }}</label>
    <button class="button button-primary">{{ __('account.save') }}</button>
</form>
