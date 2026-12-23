@php
    $store = app(\App\Services\AlertPreferences::class);
    $bot = app(\App\Services\TelegramAlerts::class);
    $telegramAvailable = $bot->available();
    $telegramLinked = \Illuminate\Support\Facades\Schema::hasTable('telegram_alert_links') && $bot->isLinked(auth()->user());
    $prefs = $store->forUser(auth()->user());
@endphp
<aside class="stack">
    <form class="card pad" method="POST" action="{{ route('inbox.settings.save') }}">
        @csrf @method('PUT')
        <h2>{{ __('fintech.channels') }}</h2>
        @foreach(['web'=>'bell','email'=>'mail','telegram'=>'send'] as $channel=>$icon)
            <label class="toggle">
                <b><x-ui-icon :name="$icon" :size="17"/>{{ $channel==='web' ? __('fintech.web') : __('alerts.channel_'.$channel) }}</b>
                <input class="switch" type="checkbox" name="{{ $channel }}" value="1" @checked($prefs[$channel]) @disabled($channel==='telegram' && !$telegramLinked)>
            </label>
        @endforeach
        <h3 class="spaced">{{ __('fintech.when') }}</h3>
        <div class="pills">
            @foreach([7,3,1,0] as $day)
                <label><input type="checkbox" name="days[]" value="{{ $day }}" @checked(in_array($day,$prefs['days'],true))><span>{{ trans_choice('alerts.lead',$day) }}</span></label>
            @endforeach
        </div>
        <details class="extra">
            <summary>{{ __('v2.advanced') }}</summary>
            @foreach([30,15] as $day)
                <label class="toggle">{{ trans_choice('alerts.lead',$day) }}<input class="switch" type="checkbox" name="days[]" value="{{ $day }}" @checked(in_array($day,$prefs['days'],true))></label>
            @endforeach
            @foreach(['weekly','monthly'] as $key)
                <label class="toggle">{{ __('alerts.kind_'.$key) }}<input class="switch" type="checkbox" name="{{ $key }}" value="1" @checked($prefs[$key])></label>
            @endforeach
            <a class="more" href="{{ route('inbox.settings') }}">{{ __('alerts.preferences') }}</a>
        </details>
        <div class="formfoot"><button class="bt primary"><x-ui-icon name="check" :size="17"/>{{ __('v2.save_prefs') }}</button></div>
    </form>
    @if($telegramAvailable || $telegramLinked)
        @include('inbox.telegram')
    @endif
</aside>
