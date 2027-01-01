{{-- Nota de aprendizaje. Un título visible nombra cada diálogo. El contenido conserva sus enlaces y formularios. --}}
@props(['id', 'title', 'closeFirst' => true])

<dialog id="{{ $id }}" aria-labelledby="{{ $id }}-title" {{ $attributes->class('nova-component nova-dialog') }}>
    <header>
        <h2 id="{{ $id }}-title">{{ $title }}</h2>
        <x-ui-button :icon-only="true" variant="ghost" data-close-dialog aria-label="{{ __('v2.close') }}" :autofocus="$closeFirst">
            <x-ui-icon name="x" :size="18" />
        </x-ui-button>
    </header>
    <div class="modal-body">
        {{ $slot }}
    </div>
</dialog>
