{{-- El selector local cambia solo el texto del documento de error. --}}
@foreach (['es','en'] as $language)
    <span lang="{{ $language }}" @if($locale !== $language) hidden @endif>{{ __('nova-errors.'.$key, [], $language) }}</span>
@endforeach
