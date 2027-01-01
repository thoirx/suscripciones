{{-- El menú de opciones conserva las fechas avanzadas y los avisos del titular. --}}
@if ($firstPaymentMade !== null)
    <p>{{ __('subscriptions.'.($firstPaymentMade ? 'first_confirmed' : 'first_due')) }}</p>
@endif
<dl class="detail-grid">
    @foreach (['start_date','anchor_date','trial_end_date','end_date'] as $date)
        @if ($item->{$date})
            <div><dt>{{ __('subscriptions.'.$date) }}</dt><dd>
                <time datetime="{{ $item->{$date}->toDateString() }}">{{ $item->{$date}->locale(app()->getLocale())->isoFormat('L') }}</time>
            </dd></div>
        @endif
    @endforeach
    @if ($item->payment_label)
        <div><dt>{{ __('subscriptions.payment_label') }}</dt><dd>{{ $item->payment_label }}</dd></div>
    @endif
</dl>
@if (($alertSettings = app(\App\Services\AlertPreferences::class))->available())
    @php($alertOptions = $alertSettings->forSubscription($item))
    <x-panel :title="__('alerts.subscription')" class="spaced">
        <form method="POST" action="{{ route('inbox.subscription.save', $item) }}" class="field-stack">
            @csrf @method('PUT')
            <label class="switchrow">{{ __('alerts.subscription_enabled') }}
                <input class="switch" type="checkbox" name="enabled" value="1" @checked($alertOptions['enabled'])>
            </label>
            <label class="switchrow">{{ __('alerts.override_days') }}
                <input class="switch" type="checkbox" name="override_days" value="1" @checked($alertOptions['days'] !== null)>
            </label>
            <fieldset>
                <legend>{{ __('alerts.days') }}</legend>
                @foreach (\App\Services\AlertPreferences::DAYS as $day)
                    <label class="bt soft">{{ trans_choice('alerts.lead', $day) }}
                        <input type="checkbox" name="days[]" value="{{ $day }}" @checked(in_array($day, $alertOptions['days'] ?? [], true))>
                    </label>
                @endforeach
            </fieldset>
            <button class="bt primary" type="submit">{{ __('account.save') }}</button>
        </form>
    </x-panel>
@endif
