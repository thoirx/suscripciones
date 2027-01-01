{{-- Los sectores, los rótulos y los detalles usan el ID de la categoría y los mismos céntimos conciliados. --}}
@props(['series','currency','monthly'])

@php
    $monthlyAmount = \App\Support\MoneyAmount::display($monthly, $currency);
    $counts = $series->countBy(fn (array $row) => $row['scope'].':'.$row['label']);
    $named = $series->countBy('label');
    $labelFor = function (array $row, int $id) use ($counts, $named): string {
        $label = $row['label'];
        if ($named[$row['label']] > 1) $label .= ' · '.__('dashboard.category_'.$row['scope']);
        if ($counts[$row['scope'].':'.$row['label']] > 1) $label .= ' #'.$id;

        return $label;
    };
    $position = 0;
@endphp
<div class="h-cats-body" data-chart-legend data-currency="{{ $currency }}">
    <div class="h-ring" aria-hidden="true">
        <svg viewBox="0 0 200 200" focusable="false">
            <circle cx="100" cy="100" r="84" stroke="#263347" stroke-width="26" fill="none" />
            @foreach ($series as $categoryId => $row)
                @php
                    $share = $monthly ? 100 * $row['amount'] / $monthly : 0;
                    $gap = min($share * .25, $series->count() > 1 ? 1.05 : 0);
                    $offset = -($position + $gap / 2);
                    $position += $share;
                    $color = config('fintech.categories.'.$row['slug'], '#77ced0');
                @endphp
                @if ($share > 0)
                    <circle cx="100" cy="100" r="84" pathLength="100" stroke="{{ $color }}"
                        stroke-dasharray="{{ $share - $gap }} 100" stroke-dashoffset="{{ $offset }}"
                        fill="none" stroke-width="26" data-sector="{{ $categoryId }}" />
                @endif
            @endforeach
        </svg>
        <span><small data-legend-label>{{ __('dashboard.monthly_total') }}</small>
            <strong data-legend-value data-minor-value="{{ $monthly }}">{{ $monthlyAmount }}</strong></span>
    </div>
    <div class="h-legends">
        @forelse ($series as $categoryId => $row)
            @php
                $id = 'category-'.$currency.'-'.$categoryId;
                $href = route('subscriptions.index', ['category'=>$categoryId,'currency'=>$currency,'status'=>'active']);
                $color = config('fintech.categories.'.$row['slug'], '#77ced0');
            @endphp
            <a class="h-legend" style="--c:{{ $color }}" data-category-id="{{ $categoryId }}" data-minor-value="{{ $row['amount'] }}"
                data-legend-share="{{ $monthly ? round($row['amount'] * 100 / $monthly) : 0 }}%"
                href="{{ $href }}" data-dialog="{{ $id }}" aria-controls="{{ $id }}" aria-haspopup="dialog">
                <span aria-hidden="true"></span><span>{{ $labelFor($row, $categoryId) }}</span>
                <b>{{ \App\Support\MoneyAmount::display($row['amount'], $currency) }}</b>
            </a>
        @empty
            <x-empty-state :title="__('dashboard.empty_categories')" />
        @endforelse
    </div>
</div>

@foreach ($series as $categoryId => $row)
    @php
        $id = 'category-'.$currency.'-'.$categoryId;
        $amount = \App\Support\MoneyAmount::display($row['amount'], $currency);
        $href = route('subscriptions.index', ['category'=>$categoryId,'currency'=>$currency,'status'=>'active']);
    @endphp
    <x-nova-dialog :id="$id" :title="$labelFor($row, $categoryId)">
        <div class="nova-month-total">
            <a class="nova-category-filter" href="{{ $href }}" aria-label="{{ __('v2.view_all').' · '.$row['label'] }}">
                {{ __('subscriptions.monthly_equivalent') }}
            </a>
            <strong data-minor-value="{{ $row['amount'] }}">{{ $amount }}</strong>
        </div>
        @foreach ($row['entries'] as $entry)
            @php($item = $entry['item'])
            <a class="nova-month-row" href="{{ route('subscriptions.show', $item) }}" data-minor="{{ $entry['amount'] }}">
                <x-catalog-mark :service="$item->catalogService" :name="$item->name" :size="37" />
                <span><b>{{ $item->name }}</b><small>{{ $item->plan }}</small></span>
                <b>{{ \App\Support\MoneyAmount::display($entry['amount'], $currency) }}</b>
                <x-ui-icon name="chevron-right" :size="15" />
            </a>
        @endforeach
    </x-nova-dialog>
@endforeach
