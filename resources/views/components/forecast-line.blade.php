@props(['series','currency','mode','events'])
<div class="plot" data-mode="{{ $mode }}" data-currency="{{ $currency }}">
    @foreach($series as $month=>$amount)
        @php
            $period = \Carbon\CarbonImmutable::parse($month.'-01')->locale(app()->getLocale());
            $title = $period->isoFormat('MMMM YYYY').' · '.\App\Support\MoneyAmount::display($amount,$currency);
            $id = 'month-'.$currency.'-'.$month;
        @endphp
        <button type="button" class="hit" aria-haspopup="dialog" aria-controls="{{ $id }}" data-dialog="{{ $id }}"
                aria-label="{{ $title }}" data-value="{{ $amount }}" data-month="{{ $period->isoFormat('MMM') }}">
            <span>{{ \App\Support\MoneyAmount::display($amount,$currency) }}</span>
        </button>
    @endforeach
</div>
@foreach($series as $month=>$amount)
    @php $id = 'month-'.$currency.'-'.$month; @endphp
    <dialog id="{{ $id }}" aria-labelledby="{{ $id }}-heading" class="m-auto">
        <header class="cardhead">
            <h2 id="{{ $id }}-heading">{{ \Illuminate\Support\Str::ucfirst(\Carbon\CarbonImmutable::parse($month.'-01')->locale(app()->getLocale())->isoFormat(app()->getLocale()==='es'?'MMMM [de] YYYY':'MMMM YYYY')) }} · {{ \App\Support\MoneyAmount::display($amount,$currency) }}</h2>
            <form method="dialog"><button class="bt ib" autofocus aria-label="{{ __('v2.close') }}"><x-ui-icon name="close"/></button></form>
        </header>
        @forelse(collect($events[$month])->sortBy('date') as $row)
            @php $item = $row['item']; $date = $row['date']->locale(app()->getLocale()); @endphp
            <a class="uprow" href="{{ route('subscriptions.show',$item) }}" data-minor="{{ $item->amount_minor }}">
                <time class="daynum" datetime="{{ $date->toDateString() }}"><b>{{ $date->day }}</b><small>{{ $date->isoFormat('MMM') }}</small></time>
                <x-catalog-mark :service="$item->catalogService" :name="$item->name" :size="34" />
                <span class="upname"><b>{{ $item->name }}</b><small>{{ trans_choice('dashboard.countdown', (int) now(auth()->user()->timezone)->startOfDay()->diffInDays(\Carbon\CarbonImmutable::parse($date->toDateString(),auth()->user()->timezone))) }}</small></span>
                <b>{{ \App\Support\MoneyAmount::display($item->amount_minor,$currency) }}</b>
            </a>
        @empty
            <p>{{ __('dashboard.empty_renewals') }}</p>
        @endforelse
    </dialog>
@endforeach
