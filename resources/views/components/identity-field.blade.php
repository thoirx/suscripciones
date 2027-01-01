{{-- Los errores quedan asociados al campo. La vista solo repone los datos no sensibles que recibe expresamente. --}}
@props(['name', 'id' => null, 'type' => 'text', 'label', 'icon', 'autocomplete', 'placeholder' => null,
    'value' => null, 'min' => null, 'max', 'help' => null, 'form', 'confirmation' => null])
@php
    $id ??= $name;
    $invalid = session('feedback_form') === $form && $errors->has($name);
    $described = array_filter([$help ? $id.'-help' : null, $invalid ? $id.'-error' : null]);
@endphp
<div class="pub-field field zs-field">
    <div class="pub-label"><label for="{{ $id }}">{{ $label }}</label>{{ $slot }}</div>
    <div class="pub-control">
        <x-ui-icon :name="$icon" :size="17" />
        <input id="{{ $id }}" name="{{ $name }}" type="{{ $type }}" autocomplete="{{ $autocomplete }}" required maxlength="{{ $max }}"
            @if ($min) minlength="{{ $min }}" @endif
            @if ($placeholder) placeholder="{{ $placeholder }}" @endif
            @if ($value !== null) value="{{ $value }}" @endif
            @if ($invalid) aria-invalid="true" @endif
            @if ($described) aria-describedby="{{ implode(' ', $described) }}" @endif
            @if ($confirmation) data-confirm-password="{{ $confirmation }}" @endif
            {{ $attributes->merge(['autocapitalize'=>'off', 'spellcheck'=>'false']) }}>
        @if ($type === 'password')
            <button class="pub-eye" type="button" data-password-toggle="{{ $id }}" aria-controls="{{ $id }}" aria-pressed="false"
                data-show="{{ __('v2.show_password') }} · {{ $label }}" data-hide="{{ __('v2.hide_password') }} · {{ $label }}"
                aria-label="{{ __('v2.show_password') }} · {{ $label }}">
                <x-ui-icon name="eye" :size="18" /><x-ui-icon name="eye-off" :size="18" hidden />
            </button>
        @endif
    </div>
    @if ($help)<small id="{{ $id }}-help" class="pub-hint">{{ $help }}</small>@endif
    <x-field-feedback :name="$name" :id="$id" :form="$form" />
</div>
