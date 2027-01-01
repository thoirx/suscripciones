<?php
/* Nota de aprendizaje.
 * Resuelve disponibilidad, canales y días de aviso y delimita las entregas del buzón a
 * un usuario. Las preferencias de una suscripción se superponen a las generales.
 */

namespace App\Services;

use App\Models\Subscription;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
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

    // Los días del titular escrito tienen prioridad. El planificador puede aportar la política ya bloqueada.
    public function forUser(User $user, ?array $defaultDays = null): array
    {
        $row = DB::table('alert_preferences')->where('user_id', $user->id)->first();

        return [
            'web' => $row ? (bool) $row->web : true, 'email' => (bool) ($row->email ?? false),
            'telegram' => (bool) ($row->telegram ?? false), 'weekly' => (bool) ($row->weekly ?? false),
            'monthly' => (bool) ($row->monthly ?? false), 'days' => $row ? json_decode($row->days, true) : ($defaultDays ?? GlobalSettings::reminderDays()),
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
        $flags = [...self::CHANNELS, 'weekly', 'monthly'];
        $values = array_combine($flags, array_map(fn ($value) => $request->boolean($value), $flags));
        $values['days'] = json_encode(array_map('intval', $data['days'] ?? []), JSON_THROW_ON_ERROR);
        $this->saveUserSettings($request->user(), $values, array_keys($values));
    }

    /** Un interruptor de la bandeja solo puede escribir una columna de su lista cerrada. */
    public function setUserChannel(User $owner, string $channel, bool $enabled): void
    {
        $this->saveUserSettings($owner, [$channel => $enabled], [$channel]);
    }

    /** Al retirar el ajuste general vuelven a aplicarse los valores que devuelve forUser. */
    public function restoreUser(User $user): void
    {
        DB::transaction(function () use ($user): void {
            User::query()->lockForUpdate()->findOrFail($user->id);
            DB::table('alert_preferences')->where('user_id', $user->id)->delete();
            $this->cancelChannels($user, ['email', 'telegram']);
        }, 3);
    }

    private function saveUserSettings(User $owner, array $values, array $columns): void
    {
        DB::transaction(function () use ($owner, $values, $columns): void {
            // El mismo bloqueo protege la comprobación previa al transporte.
            User::query()->lockForUpdate()->findOrFail($owner->id);
            DB::table('alert_preferences')->upsert([[
                'user_id' => $owner->id, ...($values + ['days' => json_encode(GlobalSettings::reminderDays(), JSON_THROW_ON_ERROR)]),
            ]], ['user_id'], $columns);
            $revoked = array_filter(self::CHANNELS, fn ($channel) => ($values[$channel] ?? null) === false);
            $this->cancelChannels($owner, $revoked);
        }, 3);
    }

    /** Se invoca con la cuenta bloqueada. Las entregas históricas se conservan. */
    public function cancelChannels(User $owner, array $channels): void
    {
        if ($channels === []) {
            return;
        }

        $events = DB::table('subscription_alerts')->where('user_id', $owner->id)->select('id');
        $this->cancelPending(DB::table('alert_deliveries')->whereIn('subscription_alert_id', $events)->whereIn('channel', $channels));
    }

    private function cancelPending(Builder $deliveries): void
    {
        (clone $deliveries)->whereIn('status', ['pending', 'retry'])
            ->update(['status' => 'skipped', 'claimed_at' => null, 'next_attempt_at' => null]);
        // Una reserva duradera puede corresponder a un envío interrumpido después de la aceptación.
        $deliveries->where('status', 'sending')
            ->update(['status' => 'uncertain', 'claimed_at' => null, 'next_attempt_at' => null]);
    }

    /** Cambia solo el interruptor de la suscripción. Los días propios se conservan. */
    public function setSubscriptionEnabled(Subscription $item, bool $enabled): void
    {
        $this->saveSubscriptionSettings($item, ['enabled' => $enabled]);
    }

    public function updateSubscription(Request $request, Subscription $item): void
    {
        $data = $request->validate(['enabled' => ['nullable', 'boolean'], 'override_days' => ['nullable', 'boolean'], ...$this->daysRules()]);
        $this->saveSubscriptionSettings($item, [
            'enabled' => $request->boolean('enabled'),
            'days' => $request->boolean('override_days') ? json_encode(array_map('intval', $data['days'] ?? []), JSON_THROW_ON_ERROR) : null,
        ]);
    }

    private function saveSubscriptionSettings(Subscription $item, array $values): void
    {
        DB::transaction(function () use ($item, $values): void {
            User::query()->lockForUpdate()->findOrFail($item->user_id);
            DB::table('subscription_alert_settings')->upsert([[
                'subscription_id' => $item->id, ...$values,
            ]], ['subscription_id'], array_keys($values));
            if (! $values['enabled']) {
                $events = DB::table('subscription_alerts')->where('user_id', $item->user_id)
                    ->where('subscription_id', $item->id)->select('id');
                $this->cancelPending(DB::table('alert_deliveries')->whereIn('subscription_alert_id', $events));
            }
        }, 3);
    }

    public function inbox(User $user): Builder
    {
        return DB::table('alert_deliveries')->join('subscription_alerts', 'subscription_alerts.id', '=', 'alert_deliveries.subscription_alert_id')
            ->where('subscription_alerts.user_id', $user->id)->where('alert_deliveries.channel', 'web')->where('alert_deliveries.status', 'sent');
    }

    /** Comparte el orden y la fecha de recepción entre lista y vista previa. */
    public function recentInbox(Builder $query): Builder
    {
        return $query->select('subscription_alerts.*', 'alert_deliveries.id as delivery_id', 'alert_deliveries.read_at')
            ->selectRaw('COALESCE(alert_deliveries.sent_at, subscription_alerts.created_at, subscription_alerts.event_date) as received_at')
            ->orderByDesc('received_at')->orderByDesc('alert_deliveries.id');
    }

    /** Lee el siguiente aviso en cola del titular y sus canales habilitados. */
    public function nextInboxReminder(User $owner, array $channels): ?object
    {
        return DB::table('subscription_alerts')->join('alert_deliveries', 'subscription_alerts.id', '=', 'alert_deliveries.subscription_alert_id')
            ->join('subscriptions', 'subscriptions.id', '=', 'subscription_alerts.subscription_id')
            ->leftJoin('subscription_alert_settings as rules', 'rules.subscription_id', '=', 'subscriptions.id')
            ->where('subscription_alerts.user_id', $owner->id)->where('subscriptions.user_id', $owner->id)
            ->where('subscriptions.status', 'active')->where(function (Builder $query): void {
                $query->whereNull('rules.enabled')->orWhere('rules.enabled', true);
            })
            ->whereIn('alert_deliveries.channel', $channels)->whereIn('alert_deliveries.status', ['pending', 'retry'])
            ->where('subscription_alerts.scheduled_for', '>=', now($owner->timezone)->toDateString())
            ->orderBy('subscription_alerts.scheduled_for')->orderBy('subscription_alerts.id')->first('subscription_alerts.*');
    }

    /** La bandeja, la campana y el lateral comparten exactamente el perímetro de entregas. */
    public function unreadCount(User $user): int
    {
        return $this->inbox($user)->whereNull('alert_deliveries.read_at')->count();
    }

    /** Resuelve las suscripciones de la bandeja dentro del mismo titular de las entregas. */
    public function inboxSubscriptions(User $user, array $ids): Collection
    {
        return Subscription::ownedBy($user)->whereKey($ids)->with('catalogService.category')->get()->keyBy('id');
    }

    private function daysRules(): array
    {
        return ['days' => ['sometimes', 'array', 'max:6'], 'days.*' => ['required', 'integer', 'distinct', Rule::in(self::DAYS)]];
    }
}
