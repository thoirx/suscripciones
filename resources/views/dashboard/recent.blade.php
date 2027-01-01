    <x-panel class="tabcard">
        <header class="cardhead"><h2>{{ __('dashboard.recent') }}</h2><a class="more" href="{{ route('subscriptions.index', array_filter(['currency'=>$currencyFilter])) }}">{{ __('v2.view_all') }} <x-ui-icon name="arrow" :size="16" /></a></header>
        <x-data-table :caption="__('dashboard.recent')" variant="renewals" class="renewal-table">
            <thead><tr>
                <th scope="col">{{ __('calendar.service') }}</th>
                <th scope="col">{{ __('subscriptions.table_amount') }}</th>
                <th scope="col">{{ __('calendar.renewal') }}</th>
                <th scope="col">{{ __('subscriptions.table_status') }}</th>
                <th scope="col" aria-label="{{ __('v2.actions') }}"></th>
            </tr></thead>
            <tbody>
                @foreach($recent->take(5) as $item)
                    <tr>
                        <td><a class="identity" href="{{ route('subscriptions.show',$item) }}">
                            <x-catalog-mark :service="$item->catalogService" :name="$item->name" :size="37" />
                            <span><b>{{ $item->name }}</b><small>{{ $item->plan ?: $item->expenseCategory->label() }}</small></span>
                        </a></td>
                        <td class="price"><b>{{ \App\Support\MoneyAmount::display($item->amount_minor,$item->currency) }}</b><small><x-frequency :item="$item"/></small></td>
                        <td class="renew renewal-cell">
                            @if($next = $renewalDates[$item->id])
                                <time datetime="{{ $next->toDateString() }}">{{ $next->locale(app()->getLocale())->isoFormat('LL') }}</time>
                            @else
                                {{ __('subscriptions.'.$renewalReasons[$item->id]) }}
                            @endif
                        </td>
                        <td class="status"><span @class(['chip', $item->status])>{{ __('subscriptions.'.$item->status) }}</span></td>
                        <td class="tail"><x-row-options :item="$item"/></td>
                    </tr>
                @endforeach
            </tbody>
        </x-data-table>
    </x-panel>
    <x-panel class="upcoming">
        <header class="cardhead"><h2>{{ __('dashboard.upcoming') }}</h2><a class="more" href="{{ route('calendar', ['mode'=>'range']) }}">{{ __('ui.calendar') }} <x-ui-icon name="arrow" :size="16" /></a></header>
        @forelse(array_slice($upcoming,0,5) as $row)
            <a class="uprow" href="{{ route('subscriptions.show',$row['item']) }}">
                <time class="daynum" datetime="{{ $row['date']->toDateString() }}"><b>{{ $row['date']->day }}</b><small>{{ $row['date']->locale(app()->getLocale())->isoFormat('MMM') }}</small></time>
                <x-catalog-mark :service="$row['item']->catalogService" :name="$row['item']->name" :size="34" />
                <span class="upname"><b>{{ $row['item']->name }}</b><small>{{ trans_choice('dashboard.countdown', (int) $today->diffInDays(\Carbon\CarbonImmutable::parse($row['date']->toDateString(), $today->timezone))) }}</small></span>
                <b>{{ \App\Support\MoneyAmount::display($row['item']->amount_minor,$row['item']->currency) }}</b>
            </a>
        @empty
            <x-empty-state :title="__('dashboard.empty_renewals')" />
        @endforelse
        <p class="sr-only">{{ __('dashboard.forecast_note') }}</p>
    </x-panel>
