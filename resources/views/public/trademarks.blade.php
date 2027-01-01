@extends('public.shell')
@section('title', __('nova-public.notice.title'))

@section('public.content')
    {{-- El índice y el texto aprobado se generan de la misma lista traducida. --}}
    @php($sections = __('nova-public.notice.sections'))
    <article class="pub-legal pub-limit">
        <div class="pub-eyebrow"><x-ui-icon name="scale" :size="18" /> ZanevSpace</div>
        <h1>{{ __('nova-public.notice.title') }}</h1>
        <p>{{ __('nova-public.notice.date') }}</p>
        <div class="pub-document">
            <nav aria-label="{{ __('nova-public.contents') }}">
                @foreach ($sections as [$heading])
                    <a href="#section-{{ $loop->index }}">{{ $heading }}</a>
                @endforeach
                <a class="pub-special" href="{{ route('catalog.credits') }}">{{ __('nova-public.view_credits') }}<x-ui-icon name="arrow-up-right" :size="16" /></a>
            </nav>
            <div>
                @foreach ($sections as $section)
                    <section id="section-{{ $loop->index }}">
                        <h2>{{ $section[0] }}</h2>
                        @foreach (array_slice($section, 1) as $paragraph)<p>{{ $paragraph }}</p>@endforeach
                    </section>
                @endforeach
            </div>
        </div>
    </article>
@endsection
