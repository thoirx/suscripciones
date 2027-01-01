{{-- Los diálogos confirman el efecto local. POST con CSRF envía PATCH o DELETE a la ruta del titular. --}}
<x-nova-dialog id="sub-more" :title="__('nova-lifecycle.more')">
    <div id="sub-actions">
        <span class="sub-id"><x-catalog-mark :service="$item->catalogService" :name="$item->name" :size="44" /><b>{{ $item->name }}</b></span>
        <a href="{{ route('subscriptions.edit',$item) }}"><x-ui-icon name="pencil" />{{ __('subscriptions.edit') }}</a>
        <button type="button" aria-haspopup="dialog" data-sub-transition="sub-detail-options">
            <x-ui-icon name="calendar-clock" />{{ __('nova-lifecycle.advanced') }}
        </button>
        @foreach ($options as $action => [$icon, $label, $title])
            <button type="button" aria-haspopup="dialog" data-sub-transition="sub-{{ $action }}" @if ($action === 'delete') data-transition="remove" @endif>
                <x-ui-icon :name="$icon" />{{ __($label) }}
            </button>
        @endforeach
    </div>
</x-nova-dialog>
<x-nova-dialog id="sub-detail-options" :title="__('nova-lifecycle.advanced')">
    @include('subscriptions.detail-options')
</x-nova-dialog>
@foreach ($options as $action => [$icon, $label, $title])
    <x-nova-dialog :id="'sub-'.$action" :title="__($title)">
        <form class="sub-transition" id="sub-transition-{{ $action }}" method="POST"
              action="{{ route($action === 'delete' ? 'subscriptions.destroy' : 'subscriptions.change', $item) }}">
            @csrf
            @method($action === 'delete' ? 'DELETE' : 'PATCH')
            @if ($action !== 'delete')<input type="hidden" name="action" value="{{ $action }}">@endif
            <span class="sub-id"><x-catalog-mark :service="$item->catalogService" :name="$item->name" :size="46" /><b>{{ $item->name }}</b></span>
            <p>{{ __($action === 'delete' ? 'nova-lifecycle.remove_notice' : 'nova-lifecycle.provider_notice') }}</p>
            @if ($action === 'resume')
                @if ($item->auto_renew)
                    <div class="sub-field">
                        <label for="sub-resume-date">{{ __('subscriptions.resume_date') }}</label>
                        <input id="sub-resume-date" type="date" name="resume_date" min="{{ $today->toDateString() }}"
                               value="{{ old('resume_date',$resumeSuggestion?->toDateString()) }}" required>
                    </div>
                @else
                    <p>{{ __('subscriptions.resume_without_charge') }}</p>
                @endif
            @endif
            <div class="sub-save">
                <button class="btn" type="button" data-close-dialog>{{ __('ui.cancel') }}</button>
                <button class="btn {{ $action === 'delete' ? 'danger' : 'primary' }}" type="submit"
                    @if ($action === 'delete') name="confirm" value="1" @endif>{{ __($label) }}</button>
            </div>
        </form>
    </x-nova-dialog>
@endforeach
