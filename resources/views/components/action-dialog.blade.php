@props(['id', 'title', 'trigger'])
<button type="button" @class(['bt', 'danger'=>$id==='delete-subscription', 'soft'=>$id!=='delete-subscription']) data-dialog="{{ $id }}">@if($id==='delete-subscription' || $id==='cancel-subscription')<x-ui-icon :name="$id==='delete-subscription' ? 'trash-2' : 'circle-x'" :size="17"/>@endif{{ $trigger }}</button>
<dialog id="{{ $id }}" aria-labelledby="{{ $id }}-title" class="panel action-dialog">
    <h2 id="{{ $id }}-title">{{ $title }}</h2>
    {{ $slot }}
    <form method="dialog"><button class="button" autofocus>{{ __('ui.cancel') }}</button></form>
</dialog>
