{{-- Conserva el disparador del módulo y el cierre nativo, con la superficie de Nova. --}}
@props(['id', 'title', 'trigger'])
<x-ui-button :variant="$id === 'delete-subscription' ? 'danger' : null" data-dialog="{{ $id }}"
    aria-haspopup="dialog" aria-controls="{{ $id }}">
    @if($id === 'delete-subscription' || $id === 'cancel-subscription')
        <x-ui-icon :name="$id === 'delete-subscription' ? 'trash-2' : 'circle-x'" :size="17" />
    @endif
    {{ $trigger }}
</x-ui-button>
<x-nova-dialog :id="$id" :title="$title" class="action-dialog">
    {{ $slot }}
    <form method="dialog"><x-ui-button type="submit">{{ __('ui.cancel') }}</x-ui-button></form>
</x-nova-dialog>
