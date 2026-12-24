@props(['form', 'fields' => [], 'target' => null])

@if (session('feedback_form') === $form && $errors->any())
    <div class="zs-issues" role="alert" tabindex="-1" data-form-feedback
        @if ($target) data-feedback-path="{{ $target['path'] }}" data-feedback-method="{{ $target['method'] }}"
            data-feedback-input="{{ json_encode(session()->getOldInput(), JSON_INVALID_UTF8_SUBSTITUTE) }}" @endif>
        <x-validation-icon />
        <div>
            <p>{{ __('feedback.review') }}</p>
            <ul>
                @foreach ($errors->getMessages() as $name => $messages)
                    @if (isset($fields[$name]))
                        <li><a href="#{{ $fields[$name][0] }}" data-feedback-link>{{ $fields[$name][1] }}</a></li>
                    @elseif ($target)
                        <li data-field-name="{{ $name }}">{{ $messages[0] }}</li>
                    @else
                        <li>{{ $messages[0] }}</li>
                    @endif
                @endforeach
            </ul>
        </div>
    </div>
@endif
