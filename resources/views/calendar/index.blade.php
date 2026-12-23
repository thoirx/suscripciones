@extends('layouts.app')
@section('title', __('ui.calendar'))
@section('content')
    @php
        $base = [...$eventFilters, 'mode'=>$mode, 'month'=>$month->format('Y-m')];
        $link = fn(array $changes) => route('calendar',array_replace($base,$changes));
        $first = $month->startOfWeek(\Carbon\CarbonInterface::MONDAY);
    @endphp
    <div class="pagehead">
        <div><h1>{{ __('ui.calendar') }}</h1><p>{{ __('fintech.calendar_intro') }}</p></div>
        <div class="actions"><a class="bt primary" data-new-subscription href="{{ route('subscriptions.create') }}"><x-ui-icon name="plus" :size="17"/>{{ __('subscriptions.create') }}</a></div>
    </div>
    <section class="card calendar">
        <div class="caltools">
            <div class="flex tight">
                @if($mode==='range')
                    <h2>{{ __('dashboard.total30') }}</h2>
                @else
                    <a class="bt ib" rel="prev" href="{{ $link(['month'=>$month->subMonth()->format('Y-m')]) }}" aria-label="{{ __('calendar.previous') }}"><x-ui-icon name="chevron-left" :size="17"/></a>
                    <h2 aria-label="{{ __('calendar.months')[$month->month-1] }} {{ $month->year }}">{{ \Illuminate\Support\Str::ucfirst($month->locale(app()->getLocale())->isoFormat(app()->getLocale()==='es'?'MMMM [de] YYYY':'MMMM YYYY')) }}</h2>
                    <a class="bt ib" rel="next" href="{{ $link(['month'=>$month->addMonth()->format('Y-m')]) }}" aria-label="{{ __('calendar.next') }}"><x-ui-icon name="chevron-right" :size="17"/></a>
                @endif
                <a class="bt soft small" href="{{ $link(['mode'=>'month','month'=>$today->format('Y-m')]) }}">{{ __('calendar.today') }}</a>
            </div>
            <div class="actions">
                <select id="calservice" class="compact" data-route-select aria-label="{{ __('calendar.service') }}">
                    <option value="{{ route('calendar',['mode'=>$mode,'month'=>$month->format('Y-m')]) }}">{{ __('fintech.all_services') }}</option>
                    @if(count($eventFilters)>1)
                        <option selected value="{{ $link([]) }}">{{ implode(' · ',array_filter([$services->firstWhere('key',$eventFilters['service']??'')['label']??null,$categories->find($eventFilters['category']??0)?->label(),$type?__('calendar.'.$type):null])) }}</option>
                    @endif
                    <optgroup label="{{ __('calendar.service') }}">
                        @if(isset($eventFilters['service']))<option value="{{ $link(['service'=>null]) }}">{{ __('fintech.all_services') }}</option>@endif
                        @foreach($services as $service)
                            <option value="{{ $link(['service'=>$service['key']]) }}" @selected(count($eventFilters)===1 && ($eventFilters['service']??null)===$service['key'])>{{ $service['label'] }}</option>
                        @endforeach
                    </optgroup>
                    <optgroup label="{{ __('catalog.category') }}">
                        @if(isset($eventFilters['category']))<option value="{{ $link(['category'=>null]) }}">{{ __('fintech.all_categories') }}</option>@endif
                        @foreach($categories as $category)
                            <option value="{{ $link(['category'=>$category->id]) }}" @selected(count($eventFilters)===1 && ($eventFilters['category']??null)==$category->id)>{{ $category->label() }}</option>
                        @endforeach
                    </optgroup>
                    <optgroup label="{{ __('calendar.type') }}">
                        @if($type)<option value="{{ $link(['type'=>null]) }}">{{ __('subscriptions.all') }}</option>@endif
                        @foreach($types as $kind)
                            <option value="{{ $link(['type'=>$kind]) }}" @selected(count($eventFilters)===1 && $type===$kind)>{{ __('calendar.'.$kind) }}</option>
                        @endforeach
                    </optgroup>
                </select>
                <div class="seg">
                    @foreach(['month','list','range'] as $choice)
                        <a @class(['bt','on'=>$mode===$choice]) @if($mode===$choice) aria-current="true" @endif href="{{ $link(['mode'=>$choice]) }}">{{ __('fintech.'.$choice) }}</a>
                    @endforeach
                </div>
            </div>
        </div>
        <div class="calstats">
            <span><x-ui-icon name="calendar-check" :size="17"/> <b data-renewal-count>{{ $renewalCount }}</b> {{ __('fintech.renewals') }}</span>
            @foreach($totals as $currency=>$amount)
                <span aria-label="{{ trans_choice('calendar.charges',$countsByCurrency[$currency]) }} · {{ $currency }}"><x-ui-icon name="wallet" :size="17"/> <b>{{ \App\Support\MoneyAmount::display($amount,$currency) }}</b> {{ __('fintech.expected') }}</span>
            @endforeach
        </div>
        @if($mode==='month')
            <div class="monthgrid">
                @foreach(__('calendar.weekdays') as $weekday)<small>{{ $weekday }}</small>@endforeach
                @foreach($days as $cell)
                    @php
                        $date = $cell ?? $first->addDays($loop->index);
                        $key = $date->toDateString();
                        $rows = $events[$key] ?? [];
                        $pick = $link(['day'=>$day?->isSameDay($date) ? null : $key]).'#agenda';
                    @endphp
                    <div @class(['calday','outside'=>!$cell,'picked'=>$day?->isSameDay($date)])>
                        <button type="button" @class(['daybutton','today'=>$today->isSameDay($date)]) @disabled(!$cell)
                            aria-label="{{ __('calendar.day_label',['date'=>$date->locale(app()->getLocale())->isoFormat('LL'),'count'=>count($rows)]) }}"
                            data-go="{{ $pick }}">{{ $date->day }}</button>
                        @foreach(array_slice($rows,0,2) as $row)
                            @php
                                $item = $row['item'];
                                $price = \App\Support\MoneyAmount::display($item->amount_minor,$item->currency);
                                $label = $item->name.' · '.__('calendar.'.$row['type']).' · '.$price;
                            @endphp
                            <a class="dayservice" href="{{ route('subscriptions.show',$item) }}" title="{{ $label }}" aria-label="{{ $label }}">
                                <x-catalog-mark :service="$item->catalogService" :name="$item->name" :size="20"/><span>{{ $item->name }}</span><b>{{ $price }}</b>
                            </a>
                        @endforeach
                        @if(count($rows)>2)<a class="bt tiny" href="{{ $pick }}">+{{ count($rows)-2 }}</a>@endif
                    </div>
                @endforeach
            </div>
        @endif
        <div class="calagenda" id="agenda">
            <div class="cardhead"><div><h2>{{ $day?->locale(app()->getLocale())->isoFormat('LL') ?? __('fintech.schedule') }}</h2></div>
                @if($day)<a class="bt soft small" href="{{ $link([]) }}">{{ __('fintech.show_all') }}</a>@endif
            </div>
            @forelse($displayEvents as $key=>$rows)
                @php($date = \Carbon\CarbonImmutable::parse($key,$today->timezone)->locale(app()->getLocale()))
                @foreach($rows as $row)
                    @php($item = $row['item'])
                    <a class="uprow" href="{{ route('subscriptions.show',$item) }}">
                        <div class="daynum"><b>{{ $date->day }}</b><small>{{ $date->isoFormat('MMM') }}</small></div>
                        <x-catalog-mark :service="$item->catalogService" :name="$item->name" :size="34"/>
                        <span class="upname"><b>{{ $item->name }}</b><small>{{ $row['type']==='renewal' ? trans_choice('dashboard.countdown',(int)$today->diffInDays($date)) : __('calendar.'.$row['type']) }}</small></span>
                        <b>{{ \App\Support\MoneyAmount::display($item->amount_minor,$item->currency) }}</b>
                    </a>
                @endforeach
            @empty
                <x-empty-state :title="__('calendar.empty')"/>
            @endforelse
        </div>
    </section>
@endsection
