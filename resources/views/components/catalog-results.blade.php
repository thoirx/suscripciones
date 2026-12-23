@props(['services','admin'=>false])
<div id="results">
    <div class="catalogcount" role="status">{{ $services->count() }} {{ __('v2.services') }}</div>
    <div class="cataloggrid">
        @foreach($services as $item)
            @php($version = $admin ? app(\App\Services\PrivateCatalog::class)->eligible($item) : null)
            <a @if($version) data-brand-dialog="brand-{{ $item->id }}" aria-haspopup="dialog" @endif class="tile"  data-service-slug="{{ $item->slug }}"
                href="{{ $admin ? route('admin.services.edit',$item) : route('subscriptions.create',['service'=>$item->slug]) }}"
                aria-label="{{ $admin ? $item->name : __('catalog.choose',['name'=>$item->name]) }}">
                <x-catalog-mark :service="$item" :size="52" />
                <b>{{ $item->name }}</b><small>{{ $item->category->label() }}</small>
                <span class="tileplus"><x-ui-icon :name="$admin ? 'settings-2':'plus'" :size="17" /></span>
            </a>
            @if($version)
                @php($visible = $item->hasPublishedLogo())
                <dialog id="brand-{{ $item->id }}" aria-labelledby="brand-label-{{ $item->id }}">
                    <header class="cardhead"><h2 id="brand-label-{{ $item->id }}">{{ $item->name }}</h2>
                        <button class="bt ib" data-close-dialog aria-label="{{ __('v2.close') }}"><x-ui-icon name="x" :size="17"/></button>
                    </header>
                    <div class="servicepick">
                        <x-catalog-mark :service="$item" :size="58"/>
                        <div><b>{{ $item->category->label() }}</b><p>{{ $item->website }}</p></div>
                    </div>
                    <p>{{ __('fintech.local_visibility') }}</p>
                    <form class="formfoot" method="POST" action="{{ route('admin.services.visibility') }}">
                        @csrf @method('PATCH')
                        <input type="hidden" name="service" value="{{ $item->id }}">
                        <input type="hidden" name="version" value="{{ $version['id'] }}">
                        <a class="bt soft" href="{{ route('admin.services.edit',$item) }}">{{ __('fintech.brand_manage') }}</a>
                        <button class="bt primary" name="action" value="{{ $visible ? 'hide' : 'show' }}">{{ __($visible ? 'fintech.hide_png' : 'fintech.show_png') }}</button>
                    </form>
                </dialog>
            @endif
        @endforeach
    </div>
    @if(!$services->count())
        <x-empty-state :title="__('catalog.empty')" />
    @endif
</div>
