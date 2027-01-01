{{-- Los ciclos no representados por un preset y el historial de fechas conservan los campos del servidor. --}}
<fieldset class="sub-fields sub-schedule">
    <legend>{{ __('subscriptions.group_billing') }}</legend>
    <div class="sub-field">
        <label for="frequency-unit">{{ __('subscriptions.frequency_unit') }}</label>
        <select id="frequency-unit" name="frequency_unit">
            @foreach ($units as $unit)
                <option value="{{ $unit }}" @selected(old('frequency_unit',$item->frequency_unit ?? 'month') === $unit)>{{ __('subscriptions.'.$unit) }}</option>
            @endforeach
        </select>
    </div>
    <div class="sub-field"><label for="frequency-interval">{{ __('subscriptions.frequency_interval') }}</label>
        <input id="frequency-interval" name="frequency_interval" type="number" min="1" max="100" step="1" value="{{ old('frequency_interval',$item->frequency_interval ?? 1) }}" required></div>
    @foreach (['start_date','trial_end_date','end_date'] as $date)
        <div class="sub-field">
            <label for="schedule-{{ $date }}">{{ __('subscriptions.'.$date) }}</label>
            <input id="schedule-{{ $date }}" type="date" name="{{ $date }}" value="{{ old($date,$item->{$date}?->toDateString() ?? ($date === 'start_date' ? $today : null)) }}" @required($date === 'start_date')>
        </div>
    @endforeach
    @unless ($editing)
        <input type="hidden" name="first_payment_made" value="0">
        <label class="sub-full"><input type="checkbox" name="first_payment_made" value="1" @checked(old('first_payment_made'))> {{ __('subscriptions.first_payment_made') }}</label>
    @elseif ($firstPaymentMade !== null)
        <p class="muted sub-full">{{ __('subscriptions.'.($firstPaymentMade ? 'first_confirmed' : 'first_due')) }}</p>
    @endunless
    <div class="sub-field">
        <label for="renewal-override">{{ __('subscriptions.renewal_override') }}</label>
        <input id="renewal-override" type="date" name="renewal_override" min="{{ $today }}" value="{{ old('renewal_override') }}">
    </div>
    @if ($schedule['legacy_date'])
        <p class="sub-full">{{ __('subscriptions.legacy_date_notice', ['date'=>$schedule['legacy_date']]) }}</p>
    @elseif ($schedule['override'])
        <p class="sub-full">{{ __('subscriptions.override_notice', ['date'=>$schedule['override']]) }}</p>
    @endif
    @if ($schedule['legacy_date'] || $schedule['override'] || $item->resume_date)
        <div class="sub-field"><label for="renewal-choice">{{ __('subscriptions.renewal_choice') }}</label>
            <select id="renewal-choice" name="renewal_choice">
                <option value="">{{ __('subscriptions.leave_date') }}</option>
                @if ($schedule['legacy_date'])<option value="keep" @selected(old('renewal_choice') === 'keep')>{{ __('subscriptions.keep_exception') }}</option>@endif
                <option value="clear" @selected(old('renewal_choice') === 'clear')>{{ __('subscriptions.clear_exception') }}</option>
            </select>
        </div>
    @endif
    <p class="muted sub-full">{{ __('subscriptions.renewal_rule') }}</p>
    <div class="sub-field sub-full"><label for="payment-label">{{ __('subscriptions.payment_label') }}</label>
        <input id="payment-label" name="payment_label" value="{{ old('payment_label',$item->payment_label) }}" maxlength="120"></div>
    <div class="sub-full"><button type="submit" class="btn small" name="preview_renewal" value="1">{{ __('subscriptions.preview') }}</button></div>
</fieldset>
