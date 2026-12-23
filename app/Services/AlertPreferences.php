<?php

namespace App\Services;

use App\Models\Subscription;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class AlertPreferences
{
    public const DAYS = [30, 15, 7, 3, 1, 0];

    public const CHANNELS = ['web', 'email', 'telegram'];

    public function available(): bool
    {
        return Schema::hasTable('alert_deliveries');
    }

    public function forUser(User $user): array
    {
        $row = DB::table('alert_preferences')->where('user_id', $user->id)->first();

        return [
            'web' => $row ? (bool) $row->web : true, 'email' => (bool) ($row->email ?? false),
            'telegram' => (bool) ($row->telegram ?? false), 'weekly' => (bool) ($row->weekly ?? false),
            'monthly' => (bool) ($row->monthly ?? false), 'days' => $row ? json_decode($row->days, true) : [7, 3, 1, 0],
        ];
    }

    public function forSubscription(Subscription $item): array
    {
        $row = DB::table('subscription_alert_settings')->where('subscription_id', $item->id)->first();

        return ['enabled' => $row ? (bool) $row->enabled : true, 'days' => isset($row->days) ? json_decode($row->days, true) : null];
    }

    public function updateUser(Request $request): void
    {
        $data = $request->validate([
            ...array_fill_keys([...self::CHANNELS, 'weekly', 'monthly'], ['nullable', 'boolean']),
            ...$this->daysRules(),
        ]);
        $values = array_map(fn ($value) => $request->boolean($value), [...self::CHANNELS, 'weekly', 'monthly']);
        DB::table('alert_preferences')->upsert([[
            'user_id' => $request->user()->id,
            ...array_combine([...self::CHANNELS, 'weekly', 'monthly'], $values),
            'days' => json_encode(array_map('intval', $data['days'] ?? []), JSON_THROW_ON_ERROR),
        ]], ['user_id']);
    }

    public function updateSubscription(Request $request, Subscription $item): void
    {
        $data = $request->validate(['enabled' => ['nullable', 'boolean'], 'override_days' => ['nullable', 'boolean'], ...$this->daysRules()]);
        DB::table('subscription_alert_settings')->upsert([[
            'subscription_id' => $item->id, 'enabled' => $request->boolean('enabled'),
            'days' => $request->boolean('override_days') ? json_encode(array_map('intval', $data['days'] ?? []), JSON_THROW_ON_ERROR) : null,
        ]], ['subscription_id']);
    }

    public function inbox(User $user): Builder
    {
        return DB::table('alert_deliveries')->join('subscription_alerts', 'subscription_alerts.id', '=', 'alert_deliveries.subscription_alert_id')
            ->where('subscription_alerts.user_id', $user->id)->where('alert_deliveries.channel', 'web')->where('alert_deliveries.status', 'sent');
    }

    private function daysRules(): array
    {
        return ['days' => ['sometimes', 'array', 'max:6'], 'days.*' => ['required', 'integer', 'distinct', Rule::in(self::DAYS)]];
    }
}
