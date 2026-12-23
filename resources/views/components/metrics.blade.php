@props(['metrics','currency'])
<div class="metrics">
                @foreach(['month'=>['wallet','#47ebc1'],'year'=>['chart-no-axes-combined','#b099fc'],'active'=>['layers','#68a5ff'],'total30'=>['calendar-clock','#ffb76d']] as $metric => [$icon,$hue])
                    <a class="metric m{{ $loop->index }}" style="--h:{{ $hue }}" href="{{ $metric === 'total30' ? route('calendar', ['mode'=>'range']) : route('subscriptions.index', array_filter(['currency'=>$currency, 'status'=>$metric === 'active' ? 'active' : null])) }}">
                        @if($loop->first)
                            <x-wave/>
                        @endif
                        <div class="metatop">
                            <span class="ibox"><x-ui-icon :name="$icon" :size="18" /></span>
                            {{ $metric === 'month' ? __('fintech.monthly_cost') : __('dashboard.'.$metric) }}
                        </div>
                        <strong class="tabular-nums" data-metric="{{ $metric }}" data-currency="{{ $currency }}">
                            {{ $metric === 'active' ? $metrics[$metric] : \App\Support\MoneyAmount::display($metrics[$metric],$currency) }}
                        </strong>
                        <div class="metasub">{{ match ($metric) {
                            'active' => trans_choice('v2.paused_count', $metrics['paused']),
                            'total30' => trans_choice('v2.charge_count', $metrics['upcoming_count']),
                            'month' => __('subscriptions.monthly_equivalent'),
                            'year' => __('fintech.estimate'),
                        } }}</div>
                    </a>
                @endforeach
            </div>
