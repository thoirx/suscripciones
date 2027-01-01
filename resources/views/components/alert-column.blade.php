{{-- Cada formulario modifica solo su canal. Las preferencias completas residen en Perfil. --}}
@props(['prefs','telegramLinked','filter'])
<section class="card ac-panel">
    <div class="ac-header"><h2>{{ __('inbox_nova.channels') }}</h2><x-ui-icon name="sliders-horizontal" :size="18"/></div>
    @foreach (['web'=>'inbox','email'=>'mail','telegram'=>'send'] as $channel => $icon)
        <form method="POST" action="{{ route('inbox.channel') }}" data-profile-autosave="{{ route('inbox.index', [], false) }}"
              data-saved-message="{{ __('alerts.saved') }}" data-failed-message="{{ __('profile_settings.save_failed') }}">
            @csrf @method('PATCH')
            <x-inbox-filters :filter="$filter"/>
            <input type="hidden" name="channel" value="{{ $channel }}">
            <input type="hidden" name="enabled" value="0">
            <label class="ac-channel">
                <span @class(['ac-chip', 'ac-mail' => $channel === 'email', 'ac-telegram' => $channel === 'telegram'])><x-ui-icon :name="$icon" :size="18"/></span>
                <b class="ac-grow">{{ $channel === 'web' ? __('profile_settings.web_inbox') : __('alerts.channel_'.$channel) }}</b>
                <input type="checkbox" role="switch" name="enabled" value="1" @checked($prefs[$channel])
                    @disabled($channel === 'telegram' && !$telegramLinked)>
            </label>
            <span class="sr-only" role="status" data-profile-save-status></span>
            <button class="bt soft small" type="button" data-profile-save-retry hidden>{{ __('profile_settings.retry') }}</button>
            @if ($channel !== 'telegram' || $telegramLinked)
                <noscript><button class="bt soft small" type="submit">{{ __('account.save') }}</button></noscript>
            @endif
        </form>
    @endforeach
    <a class="ac-action" href="{{ route('inbox.settings') }}">{{ __('inbox_nova.manage') }} <x-ui-icon name="arrow-right" :size="16"/></a>
    <p class="ac-caption">{{ __('inbox_nova.channel_caption') }}</p>
</section>
