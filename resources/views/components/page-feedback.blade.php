{{-- Los avisos persistentes se anuncian al recibir la respuesta del servidor. --}}
@if (session('status'))
    <div class="notice nova-component nova-notice notice-success" data-toast>
        <x-ui-icon name="circle-check" :size="18" />
        <span role="status">{{ session('status') }}</span>
        <x-ui-button :icon-only="true" variant="ghost" data-dismiss-toast hidden aria-label="{{ __('v2.close') }}">
            <x-ui-icon name="x" :size="17" />
        </x-ui-button>
    </div>
@endif
@foreach (['error', 'warning', 'info'] as $level)
    @if (is_string(session($level)) && session($level) !== '')
        <div class="notice nova-component nova-notice notice-{{ $level }}" role="{{ $level === 'error' ? 'alert' : 'status' }}">{{ session($level) }}</div>
    @endif
@endforeach
@if ($target = session('feedback_target'))
    <x-form-feedback :form="session('feedback_form')" :target="$target" />
@endif
@if ($errors->any() && (! session()->has('feedback_form') || session('feedback_form') === 'locale.update'))
    <div class="zs-issues" role="alert" tabindex="-1" data-form-feedback>
        <x-validation-icon />
        <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
@endif
