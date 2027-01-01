@extends('public.shell')
@section('title', __('nova-public.credits_title'))

@section('public.content')
    {{-- La atribución, la fuente y el PNG se vinculan a la misma versión visible. --}}
    <section class="pub-legal pub-limit" id="trademark-notice">
        <a class="pub-special" href="{{ route('catalog.trademarks') }}"><x-ui-icon name="arrow-left" :size="17" />{{ __('nova-public.trademarks') }}</a>
        <h1>{{ __('nova-public.credits_title') }}</h1>
        <p>{{ __('nova-public.credits_intro') }}</p>
        @if ($credits->isNotEmpty())
            <div class="pub-license">
                @foreach ($credits as $item)
                    <article>
                        <x-catalog-mark :service="$item['service']" :size="42" />
                        <div>
                            <h2>{{ $item['service']->name }}</h2>
                            <p>{{ $item['credit']['author'] }}</p>
                            <a href="{{ $item['source'] }}" rel="noopener noreferrer" target="_blank">{{ __('catalog.credits_original') }}<x-ui-icon name="arrow-up-right" :size="15" /></a>
                            · <a href="{{ $item['credit']['license'] }}" rel="noopener noreferrer" target="_blank">CC BY-SA 4.0<x-ui-icon name="arrow-up-right" :size="15" /></a>
                            <p>{{ __('catalog.credits_changes') }}</p>
                            <a href="{{ route('catalog.logo', $item['service']) }}">{{ __('nova-public.download') }}</a>
                            <small>{{ __('nova-public.version') }} · SHA-256 <code>{{ $item['sha256'] }}</code></small>
                        </div>
                    </article>
                @endforeach
            </div>
        @endif
        <details class="pub-fonts">
            <summary>{{ __('nova-public.fonts') }} <x-ui-icon name="chevron-down" :size="16" /></summary>
            @foreach (['inter'=>'Inter','manrope'=>'Manrope','lucide'=>'Lucide'] as $name => $label)
                @unless ($loop->first) · @endunless
                <a href="{{ route('catalog.license', ['name'=>$name]) }}" rel="noopener noreferrer" target="_blank">{{ $label }}<x-ui-icon name="arrow-up-right" :size="15" /></a>
            @endforeach
        </details>
        <label for="pub-find" class="pub-lab">{{ __('nova-public.find') }}</label>
        <input type="search" id="pub-find" placeholder="{{ __('nova-public.find') }}" autocomplete="off">
        <p role="status" id="pub-count" data-template="{{ __('nova-public.sources') }}">{{ __('nova-public.sources', ['shown'=>$sources->count(), 'total'=>$sources->count()]) }}</p>
        <div class="pub-sources">
            @foreach ($sources as $item)
                <a href="{{ $item['source'] }}" rel="noopener noreferrer" target="_blank" data-public-source data-name="{{ $item['service']->name }}">
                    <x-catalog-mark :service="$item['service']" :size="34" />
                    <span>{{ $item['service']->name }}</span><x-ui-icon name="arrow-up-right" :size="16" />
                </a>
            @endforeach
        </div>
        <p data-public-empty @if ($sources->isNotEmpty()) hidden @endif>{{ __('nova-public.find_empty') }}</p>
        <button class="btn" type="button" id="pub-more" hidden>{{ __('nova-public.more') }}<x-ui-icon name="chevron-down" :size="16" /></button>
    </section>
@endsection
