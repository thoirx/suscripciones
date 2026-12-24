@if (session('status'))
    <div class="notice notice-success" role="status">{{ session('status') }}</div>
@endif
@foreach (['error', 'warning', 'info'] as $level)
    @if (is_string(session($level)) && session($level) !== '')
        <div class="notice notice-{{ $level }}" role="{{ $level === 'error' ? 'alert' : 'status' }}">{{ session($level) }}</div>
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
