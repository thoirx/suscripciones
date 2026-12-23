@props(['item'])
{{ trans('subscriptions.presets')[$item->frequency_interval.':'.$item->frequency_unit] ?? $item->frequency_interval.' · '.__('subscriptions.'.$item->frequency_unit) }}
