{{-- La diferencia usa la misma moneda del límite y de la cuota mensual. --}}
@php
    $over = $budget['excess'] > 0;
    $difference = $over ? $budget['excess'] : $budget['remaining'];
@endphp
{{ __($over ? 'budgets.over' : 'budgets.remaining') }}
<b data-budget-balance="{{ $difference }}">{{ \App\Support\MoneyAmount::display($difference, $currency) }}</b>
