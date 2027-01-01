{{-- Conserva el identificador que el campo usa para asociar su error. --}}
@props(['name', 'id', 'form' => null])

@if (($form === null || session('feedback_form') === $form) && $errors->has($name))
    <p id="{{ $id }}-error" class="zs-message nova-component nova-field-error"><x-validation-icon /><span>{{ $errors->first($name) }}</span></p>
@endif
