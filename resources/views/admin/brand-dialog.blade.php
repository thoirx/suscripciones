{{-- El cambio de categoría conserva el slug, nombre y disponibilidad. La decisión gráfica se revisa aparte. --}}
@php
    $shown = isset($visible[$service->id]);
    $localVersion = $private->eligible($service);
    $version = $shown ? ($service->approvedLogo ?? $service->logoVersions->first()) : $service->logoVersions->first();
@endphp
<x-nova-dialog id="adm-brand-{{ $service->id }}" class="adm-brand-modal" :title="$service->name">
    <div class="adm-dialog">
        <div class="adm-logo-preview">
            <span>@include('admin.brand-preview', ['size'=>68])</span>
            <span>@include('admin.brand-preview', ['size'=>68])</span>
        </div>
        <form method="POST" action="{{ route('admin.services.category.update',$service) }}" class="adm-dialog" id="adm-brand-save-{{ $service->id }}">
            @csrf @method('PATCH')
            <label class="adm-field">{{ __('catalog.category') }}
                <select name="catalog_category_id" required>
                    @foreach($categories as $category)
                        <option value="{{ $category->id }}" @selected($service->catalog_category_id === $category->id)>{{ $category->label() }}</option>
                    @endforeach
                </select>
            </label>
        </form>
        <div class="adm-setting">
            <span class="adm-caption"><strong>{{ __('admin_brands.logo_visibility') }}</strong><small>{{ __('admin_brands.'.($shown ? 'visible':'hidden')) }}</small></span>
            {{-- La vista local admite el interruptor inmediato. Una decisión por versión pasa por el lote confirmado. --}}
            @if($localVersion)
                <form method="POST" action="{{ route('admin.services.visibility') }}">
                    @csrf @method('PATCH')
                    <input type="hidden" name="service" value="{{ $service->id }}">
                    <input type="hidden" name="version" value="{{ $localVersion['id'] }}">
                    <button class="adm-brand-switch" name="action" value="{{ $shown ? 'hide':'show' }}" role="switch" aria-checked="{{ $shown ? 'true':'false' }}" aria-label="{{ __('admin_brands.logo_visibility') }}"></button>
                </form>
            @else
                <a class="adm-btn small" href="{{ route('admin.services.index',['review'=>1, 'q'=>$service->slug]) }}">{{ __('admin_brands.batch') }}<x-ui-icon name="arrow-up-right" :size="15"/></a>
            @endif
        </div>
        <dl>
            <div><dt>{{ __('catalog.logo_versions') }}</dt><dd><a class="adm-link" href="{{ route('admin.services.edit',$service) }}">{{ __('admin_brands.version_history') }}<x-ui-icon name="chevron-right" :size="15"/></a></dd></div>
            <div><dt>{{ __('catalog.source') }}</dt><dd>{{ $version?->source ?? '—' }}</dd></div>
        </dl>
        <div class="adm-form-end">
            <button type="button" class="adm-btn ghost" data-close-dialog>{{ __('admin_users.cancel') }}</button>
            <button type="submit" class="adm-btn primary" form="adm-brand-save-{{ $service->id }}"><x-ui-icon name="check" :size="17"/>{{ __('admin_brands.save') }}</button>
        </div>
    </div>
</x-nova-dialog>
