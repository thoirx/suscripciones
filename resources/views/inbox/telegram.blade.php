<x-panel :title="__('alerts.channel_telegram')" class="spaced">
    @if ($telegramLinked)
        <p>{{ __('alerts.telegram_linked') }}</p>
        @if($telegramAvailable)
            <form method="POST" action="{{ route('telegram.test') }}">@csrf
                <button class="bt soft">{{ __('alerts.telegram_test') }}</button>
            </form>
        @endif
        <form method="POST" action="{{ route('telegram.revoke') }}">@csrf @method('DELETE')
            <button class="bt danger">{{ __('alerts.telegram_disconnect') }}</button>
        </form>
    @elseif($telegramAvailable)
        <p>{{ __('alerts.telegram_help') }}</p>
        <form method="POST" action="{{ route('telegram.start') }}">@csrf
            <button class="bt primary">{{ __('alerts.telegram_connect') }}</button>
        </form>
        @if(session('telegram_start'))
            <a class="bt soft" href="{{ session('telegram_start') }}" rel="noreferrer">{{ __('alerts.telegram_open') }}</a>
        @endif
        <form method="POST" action="{{ route('telegram.confirm') }}" class="field-stack">@csrf
            <label>{{ __('alerts.telegram_challenge') }}
                <input name="telegram_code" type="text" inputmode="numeric" pattern="[0-9]{8}" maxlength="8" autocomplete="one-time-code" required>
            </label>
            <button class="bt primary">{{ __('alerts.telegram_confirm') }}</button>
        </form>
    @endif
</x-panel>
