{{-- Solo el fragmento de resultados viaja al diálogo. Blade conserva el escapado de nombres. --}}
<div data-workspace-fragment>
    @forelse (collect($groups)->filter(fn ($rows) => $rows->isNotEmpty()) as $title => $rows)
        <h4>{{ __($title === 'v2.pages' ? 'v2.quick_pages' : $title) }}</h4>
        @foreach ($rows as $result)
            @include('search.result', ['quick' => true])
        @endforeach
    @empty
        <p class="z-result-message">{{ __('v2.no_results') }}</p>
    @endforelse
</div>
