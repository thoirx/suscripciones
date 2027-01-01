{{-- Los cambios de lectura vuelven a la selección actual mediante parámetros validados. --}}
@props(['filter'])
<input type="hidden" name="status" value="{{ $filter['status'] }}">
<input type="hidden" name="type" value="{{ $filter['type'] }}">
@if ($filter['page'])
    <input type="hidden" name="page" value="{{ $filter['page'] }}">
@endif
