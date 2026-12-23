@props(['item'])
<button type="button" class="bt ib" aria-haspopup="dialog" data-dialog="options-{{ $item->id }}" aria-label="{{ __('v2.open_detail',['name'=>$item->name]) }}">
    <svg viewBox="0 0 24 24" width="17" height="17" fill="currentColor" aria-hidden="true"><circle cx="5" cy="12" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="19" cy="12" r="2"/></svg>
</button>
<dialog id="options-{{ $item->id }}" aria-labelledby="title-{{ $item->id }}" class="m-auto">
    <header class="cardhead"><h2 id="title-{{ $item->id }}">{{ $item->name }}</h2>
        <form method="dialog"><button class="bt ib" autofocus aria-label="{{ __('v2.close') }}"><x-ui-icon name="close"/></button></form>
    </header>
    <div class="actions">
        <a class="bt soft" href="{{ route('subscriptions.show',$item) }}">{{ __('subscriptions.details') }}</a>
        <a class="bt primary" href="{{ route('subscriptions.edit',$item) }}">{{ __('subscriptions.edit') }}</a>
    </div>
</dialog>
