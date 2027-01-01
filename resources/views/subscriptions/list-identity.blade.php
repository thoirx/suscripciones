{{-- Una misma identidad y ruta privada sirven para la fila y la tarjeta. --}}
<a class="sub-open" href="{{ route('subscriptions.show', $item) }}">
    <span class="sub-id"><x-catalog-mark :service="$item->catalogService" :name="$item->name" :size="$size"/>
        <span><b>{{ $item->name }}</b><small>{{ $item->plan ?: $item->expenseCategory->label() }}</small></span>
    </span>
</a>
