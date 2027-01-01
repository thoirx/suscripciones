@extends('layouts.app')

@section('title', $service->name)
@section('section', __('ui.admin_catalog'))

@section('content')
    <header class="pagehead">
        <h1>{{ $service->name }}</h1>
        <div class="actions">
            <a class="bt soft" href="{{ route('admin.services.index') }}"><x-ui-icon name="arrow-left" :size="17"/>{{ __('admin_brands.catalog_return') }}</a>
            <a class="bt soft" href="{{ route('admin.services.index',['review'=>1, 'q'=>$service->slug]) }}">{{ __('admin_brands.batch') }}</a>
        </div>
    </header>
    <div class="panel-grid">
        <x-panel :title="__('catalog.manage_services')">
            <x-catalog-service-form :action="route('admin.services.update',$service)" :categories="$categories" :service="$service" />
        </x-panel>
        <x-panel :title="__('catalog.submit_logo')">
            <form method="POST" enctype="multipart/form-data" action="{{ route('admin.services.logos.upload',$service) }}" class="field-stack">
                @csrf
                <label>{{ __('catalog.png') }}<input class="block" name="logo" type="file" accept="image/png" required></label>
                <label>{{ __('catalog.source') }}<input class="block" name="source" type="url" maxlength="500" required></label>
                <label>{{ __('catalog.terms') }}<input class="block" name="terms" maxlength="500" required></label>
                <label>{{ __('catalog.attribution') }}<input class="block" name="attribution" maxlength="240"></label>
                <button class="button button-primary">{{ __('catalog.submit_logo') }}</button>
            </form>
        </x-panel>
    </div>
    <x-panel :title="__('catalog.logo_versions')" class="nova-brand-versions">
        <x-catalog-mark :service="$service" />
        @if($service->logo_approved_at)
            <form method="POST" action="{{ route('admin.services.logos.withdraw',$service) }}">@csrf @method('DELETE')
                <button class="button" name="confirmed" value="1">{{ __('catalog.withdraw_logo') }}</button>
            </form>
        @endif
        @foreach($logos as $logo)
            <details>
                <summary>{{ __('admin_brands.version',['id'=>$logo->id]) }} · {{ __('catalog.logo_'.$logo->status) }} ·
                    <time datetime="{{ $logo->created_at->toIso8601String() }}">{{ $logo->created_at->copy()->setTimezone(auth()->user()->timezone)->locale(app()->getLocale())->isoFormat('LLL') }}</time>
                </summary>
                <dl>
                    <dt>{{ __('catalog.source') }}</dt><dd class="break-all">{{ $logo->source }}</dd>
                    <dt>{{ __('catalog.terms') }}</dt><dd>{{ $logo->terms }}</dd>
                    <dt>{{ __('catalog.attribution') }}</dt><dd>{{ $logo->attribution }}</dd>
                    @if($author = $logo->provenance['author'] ?? null)
                        <dt>{{ __('catalog.source_author') }}</dt><dd>{{ $author }}</dd>
                    @endif
                    @if($url = $logo->provenance['terms_url'] ?? null)
                        <dt>{{ __('catalog.terms_url') }}</dt><dd class="break-all">{{ $url }}</dd>
                    @endif
                    <dt>SHA-256</dt><dd class="break-all font-mono">{{ $logo->sha256 }}</dd>
                    @if($inputHash = $logo->provenance['input_sha256'] ?? null)
                        <dt>{{ __('catalog.input_digest') }}</dt><dd class="break-all font-mono">{{ $inputHash }}</dd>
                    @endif
                    @if($credit = $logo->provenance['publication']['credit'] ?? null)
                        <dt>{{ __('admin_brands.credit') }}</dt><dd>{{ $credit['author'] ?? '' }}</dd>
                        <dt>{{ __('admin_brands.license') }}</dt><dd>{{ $credit['license'] ?? '' }}</dd>
                    @endif
                    @if($destinations = $publicationDecisions[$logo->id] ?? [])
                        <dt>{{ __('admin_brands.destinations') }}</dt>
                        <dd>{{ __('admin_brands.local') }} · {{ __('admin_brands.'.$destinations['localhost']) }}</dd>
                        <dd>{{ __('admin_brands.production') }} · {{ __('admin_brands.'.$destinations['production']) }}</dd>
                    @endif
                    @if($logo->approval_reference)<dt>{{ __('catalog.reference') }}</dt><dd>{{ $logo->approval_reference }}</dd>@endif
                </dl>
                @if($logo->status === 'pending' || in_array($logo->status, \App\Models\CatalogLogo::RESTORABLE, true))
                    <img src="{{ route('admin.services.logos.preview',[$service,$logo]) }}" alt="{{ __('catalog.preview') }}" width="64" height="64">
                @endif
                @if(in_array($logo->status, \App\Models\CatalogLogo::RESTORABLE, true))
                    <form method="POST" action="{{ route('admin.services.logos.restore',[$service,$logo]) }}" class="field-stack">
                        @csrf
                        <input type="hidden" name="sha256" value="{{ $logo->sha256 }}">
                        <input type="hidden" name="status" value="{{ $logo->status }}">
                        <label>{{ __('catalog.reference') }}<input class="block" name="reference" maxlength="240" required></label>
                        <label><input name="confirmed" type="checkbox" value="1" required> {{ __('catalog.owner_confirmed') }}</label>
                        <button class="button button-primary">{{ __('catalog.restore_logo') }}</button>
                    </form>
                @endif
                @if($logo->status === 'pending')
                    <form method="POST" action="{{ route('admin.services.logos.approve',[$service,$logo]) }}" class="field-stack">
                        @csrf
                        <input type="hidden" name="sha256" value="{{ $logo->sha256 }}">
                        <label>{{ __('catalog.reference') }}<input class="block" name="reference" maxlength="240" required></label>
                        <label><input name="confirmed" type="checkbox" value="1" required> {{ __('catalog.owner_confirmed') }}</label>
                        <button class="button button-primary">{{ __('catalog.approve_logo') }}</button>
                    </form>
                    <form method="POST" action="{{ route('admin.services.logos.reject',[$service,$logo]) }}" class="field-stack">
                        @csrf
                        <input type="hidden" name="sha256" value="{{ $logo->sha256 }}">
                        <label>{{ __('catalog.rejection_reason') }}<input class="block" name="reference" maxlength="240" required></label>
                        <button class="button">{{ __('catalog.reject_logo') }}</button>
                    </form>
                @endif
            </details>
        @endforeach
    </x-panel>
    <x-panel :title="__('admin_brands.history')" class="nova-brand-versions">
        <ul class="nova-brand-history">
            @forelse($reviewHistory as $event)
                @php($happened = \Carbon\CarbonImmutable::parse($event['date'], 'UTC')->tz(auth()->user()->timezone)->locale(app()->getLocale()))
                <li>
                    <strong>{{ __('admin_brands.history_actions.'.str($event['action'])->afterLast('.')) }}</strong>
                    · {{ __('admin_brands.version',['id'=>$event['version']]) }}
                    · <time datetime="{{ $happened->toIso8601String() }}">{{ $happened->isoFormat('LLL') }}</time>
                    @if($event['sha256'])<p>SHA-256 · <code>{{ $event['sha256'] }}</code></p>@endif
                    @if($event['reference'])<p>{{ __('catalog.reference') }} · {{ $event['reference'] }}</p>@endif
                    @if($event['previous'])<p>{{ __('admin_brands.previous') }} · {{ __('catalog.logo_'.$event['previous']) }}</p>@endif
                </li>
            @empty
                <li>{{ __('admin_brands.history_empty') }}</li>
            @endforelse
        </ul>
    </x-panel>
@endsection
