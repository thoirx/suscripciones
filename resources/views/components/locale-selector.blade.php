{{-- Los selectores de cabecera y cuenta envían el mismo retorno validado, con IDs propios. --}}
@props(['id'=>'site-locale'])
<form id="{{ $id }}" {{ $attributes->class(['langs' => ! $attributes->has('class')])->except(['compact']) }} method="POST" action="{{ route('locale.update') }}" aria-label="{{ __('ui.language') }}">
    @csrf
    @php($return = \App\Http\Controllers\LocaleController::returnFields(request()))
    <input type="hidden" name="return_route" value="{{ $return['route'] }}">
    @if($return['id'] !== null)
        <input type="hidden" name="return_id" value="{{ $return['id'] }}">
    @endif
    @foreach($return['filters'] as $name => $value)
        <input type="hidden" name="return_filters[{{ $name }}]" value="{{ $value }}">
    @endforeach
    @foreach(['es'=>'Español','en'=>'English'] as $lang=>$label)
        <button type="submit" name="locale" value="{{ $lang }}" lang="{{ $lang }}" aria-label="{{ $label }}" aria-pressed="{{ app()->getLocale()===$lang ? 'true':'false' }}">{{ strtoupper($lang) }}</button>
    @endforeach
</form>
