{{-- Cada casilla identifica la revisión completa que autoriza el operador, incluso al retirar. --}}
<x-nova-dialog id="adm-brand-batch" class="adm-brand-modal adm-batch-modal" :title="__('admin_brands.batch')" :data-brands-batch="$review ? 'open' : 'closed'">
    <div class="adm-dialog">
        <form method="GET" action="{{ route('admin.services.index') }}" class="adm-batch-filter">
            <input type="hidden" name="review" value="1">
            <label class="adm-field">{{ __('admin_brands.search') }}<input type="search" name="q" maxlength="120" value="{{ $search }}"></label>
            <label class="adm-field">{{ __('catalog.logo_versions') }}
                <select name="logo_status">
                    <option value="">{{ __('subscriptions.all') }}</option>
                    @foreach($states as $state)
                        <option value="{{ $state }}" @selected($logoStatus === $state)>{{ __('catalog.logo_'.$state) }}</option>
                    @endforeach
                </select>
            </label>
            <button class="adm-btn" type="submit">{{ __('catalog.apply') }}</button>
        </form>
        @if($batchVersions->isEmpty())
            <p>{{ __('admin_brands.no_versions') }}</p>
        @else
            <form method="POST" action="{{ route('admin.services.logos.batch', $review ? ['review'=>1] : []) }}" class="adm-dialog logo-batch-form">
                @csrf
                <fieldset class="adm-batch-list">
                    <legend>{{ __('admin_brands.selection') }}</legend>
                    @foreach($batchVersions as $logo)
                        <label class="adm-batch-choice">
                            <input type="checkbox" class="logo-selection" name="selection[]" value="{{ $logo->catalog_service_id }}:{{ $logo->id }}:{{ $logo->sha256 }}:{{ $logo->status }}">
                            <span><strong>{{ $logo->service->name }}</strong> · {{ __('catalog.logo_'.$logo->status) }} · <code>{{ substr($logo->sha256, 0, 12) }}</code></span>
                        </label>
                    @endforeach
                </fieldset>
                <label class="adm-field">{{ __('catalog.logo_batch_action') }}
                    <select name="operation" required>
                        <option value="">{{ __('catalog.logo_choose_operation') }}</option>
                        @foreach(['approve','reject','withdraw','restore'] as $operation)
                            <option value="{{ $operation }}" @selected(old('operation')===$operation)>{{ __('catalog.'.$operation.'_logo') }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="adm-field">{{ __('catalog.reference') }}<input name="reference" maxlength="240" value="{{ old('reference') }}" required></label>
                <label class="adm-batch-choice"><input name="confirmed" type="checkbox" value="1" required> {{ __('catalog.logo_confirm_selection') }}</label>
                <div class="adm-form-end">
                    <button type="button" class="adm-btn ghost" data-close-dialog>{{ __('admin_users.cancel') }}</button>
                    <button type="submit" class="adm-btn primary">{{ __('catalog.logo_apply_selection') }}</button>
                </div>
            </form>
        @endif
    </div>
</x-nova-dialog>
