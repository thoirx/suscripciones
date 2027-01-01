<?php

/* Nota de aprendizaje. Genera y reclama avisos por titular según consentimientos y políticas vigentes. */

namespace App\Services;

use App\Enums\AccountStatus;
use App\Models\Subscription;
use App\Models\User;
use App\Notifications\SubscriptionReminder;
use App\Support\AccountOrigin;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;
use Throwable;

/** Genera entregas por titular y distingue reserva, aceptación y resultado dudoso del transporte. */
class SubscriptionAlerts
{
    public function __construct(
        private AlertPreferences $preferences,
        private Recurrence $recurrence,
        private TelegramAlerts $telegram,
    ) {}

    public function generate(): int
    {
        $created = 0;
        User::query()->where('status', AccountStatus::Active->value)->whereNotNull('email_verified_at')->chunkById(100,
            function ($users) use (&$created): void {
                foreach ($users as $user) {
                    $today = $this->recurrence->todayFor($user->timezone);
                    $preferences = $this->effectivePreferences($user);
                    $channels = $this->channels($user, $preferences);
                    if ($channels === []) continue;

                    foreach (['weekly' => $today->isMonday(), 'monthly' => $today->day === 1] as $kind => $due) {
                        if ($due && $preferences[$kind]) {
                            $created += $this->queue($user, null, $kind, $today, $today, 0, $channels);
                        }
                    }
                    Subscription::ownedBy($user)->where('status', 'active')->withRenewalHistory()->chunkById(100,
                        function ($items) use ($user, $today, $preferences, $channels, &$created): void {
                            foreach ($items as $item) {
                                $setting = $this->preferences->forSubscription($item);
                                if (! $setting['enabled']) continue;
                                foreach ($setting['days'] ?? $preferences['days'] as $days) {
                                    $event = $today->addDays($days);
                                    foreach (['renewal', 'trial', 'expiry'] as $kind) {
                                        if ($this->matches($item, $kind, $event, $today)) {
                                            $created += $this->queue($user, $item, $kind, $event, $today, $days, $channels);
                                        }
                                    }
                                }
                            }
                        });
                }
            });

        return $created;
    }

    public function dispatch(int $limit): array
    {
        DB::table('alert_deliveries')->where('status', 'sending')->where('claimed_at', '<', now()->subMinutes(10))
            ->update(['status' => 'uncertain', 'claimed_at' => null]);
        return $this->dispatchDue($this->due(['pending', 'retry']), $limit);
    }

    /** El reintento autorizado procesa solo fallos temporales de correo vencidos y con presupuesto. */
    public function retryableEmail(): Builder
    {
        return $this->due(['retry'])->where('channel', 'email')->where('attempts', '<', 3);
    }

    public function retryEmail(int $limit): array
    {
        return $this->dispatchDue($this->retryableEmail(), $limit);
    }

    private function due(array $statuses): Builder
    {
        return DB::table('alert_deliveries')->whereIn('status', $statuses)
            ->where(fn ($query) => $query->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now()));
    }

    private function dispatchDue(Builder $eligible, int $limit): array
    {
        $ids = (clone $eligible)->orderBy('id')->limit($limit)->pluck('id');
        $results = [];
        foreach ($ids as $id) {
            // Repite el mismo predicado al reclamar, incluso para una tanda manual.
            $claim = (clone $eligible)->where('id', $id)
                ->update(['status' => 'sending', 'attempts' => DB::raw('attempts + 1'), 'claimed_at' => now()]);
            if ($claim !== 1) continue;

            $status = $this->complete($id);
            if ($status !== null) {
                $results[$status] = ($results[$status] ?? 0) + 1;
            }
        }

        return $results;
    }

    /** La reserva se confirma antes del transporte. Esta transacción nunca se reintenta automáticamente. */
    private function complete(int $id): ?string
    {
        $alert = DB::table('subscription_alerts')->whereIn('id', DB::table('alert_deliveries')
            ->where('id', $id)->select('subscription_alert_id'))->first();
        if (! $alert) {
            return null;
        }

        return DB::transaction(function () use ($id, $alert): ?string {
            $user = User::query()->lockForUpdate()->find($alert->user_id);
            // Leer tras adquirir el bloqueo evita reutilizar preferencias anteriores a una revocación.
            $delivery = DB::table('alert_deliveries')->where('id', $id)->where('status', 'sending')->first();
            if (! $delivery) {
                return null;
            }

            $status = $this->deliver($delivery, $alert, $user);
            if ($status === 'retry' && $delivery->attempts >= 3) {
                $status = 'failed';
            }
            $recorded = DB::table('alert_deliveries')->where('id', $id)->where('status', 'sending')->update([
                'status' => $status, 'claimed_at' => null,
                'sent_at' => $status === 'sent' ? now() : null,
                'next_attempt_at' => $status === 'retry' ? now()->addMinutes(5 * $delivery->attempts) : null,
            ]);

            return $recorded === 1 ? $status : null;
        });
    }

    /** Combina política y consentimiento; la confirmación de entrega bloquea la política hasta terminar. */
    private function effectivePreferences(User $user, bool $locked = false): array
    {
        $policy = GlobalSettings::alertPolicy($locked);
        $effective = $this->preferences->forUser($user, GlobalSettings::reminderDays($policy[GlobalSettings::LEAD]));
        $effective['email'] = $effective['email'] && $policy[GlobalSettings::EMAIL] === '1';
        $effective['telegram'] = $effective['telegram'] && $policy[GlobalSettings::TELEGRAM] === '1';
        $effective['weekly'] = $effective['weekly'] && $policy[GlobalSettings::WEEKLY] === '1';

        return $effective;
    }

    private function channels(User $user, array $settings): array
    {
        return array_filter(AlertPreferences::CHANNELS, fn ($channel) => $settings[$channel]
            && ($channel !== 'telegram' || ($this->telegram->available() && $this->telegram->isLinked($user))));
    }

    private function matches(Subscription $item, string $kind, CarbonImmutable $event, CarbonImmutable $today): bool
    {
        if ($item->status !== 'active' || $item->start_date->toDateString() > $event->toDateString()
            || ($item->end_date && $item->end_date->toDateString() < $today->toDateString())) {
            return false;
        }

        return match ($kind) {
            'renewal' => iterator_to_array($this->recurrence->dates($item, $event, $event)) !== [],
            'trial' => $item->trial_end_date?->toDateString() === $event->toDateString()
                && (! $item->end_date || $event->toDateString() <= $item->end_date->toDateString()),
            'expiry' => $item->end_date?->toDateString() === $event->toDateString(),
            default => false,
        };
    }

    private function queue(User $user, ?Subscription $item, string $kind, CarbonImmutable $event, CarbonImmutable $today, int $days, array $channels): int
    {
        $eventKey = hash('sha256', implode(':', [$user->id, $item?->id ?? 0, $kind, $event->toDateString(), $days]));

        return DB::transaction(function () use ($user, $item, $kind, $event, $today, $days, $eventKey, $channels): int {
            $current = User::query()->lockForUpdate()->find($user->id);
            if (! $current || $current->status !== AccountStatus::Active || ! $current->hasVerifiedEmail()
                || ! $this->recurrence->todayFor($current->timezone)->isSameDay($today)) {
                return 0;
            }
            $settings = $this->effectivePreferences($current, locked: true);
            $channels = array_intersect($channels, $this->channels($current, $settings));
            if ($item) {
                $item = Subscription::ownedBy($current)->withRenewalHistory()->find($item->id);
            }
            if ($channels === [] || ! $this->eligible($item, $kind, $event, $today, $days, $settings)) {
                return 0;
            }

            $inserted = DB::table('subscription_alerts')->insertOrIgnore([
                'user_id' => $user->id, 'subscription_id' => $item?->id, 'event_key' => $eventKey, 'kind' => $kind,
                'label' => $item?->name, 'event_date' => $event->toDateString(), 'scheduled_for' => $today->toDateString(),
                'lead_days' => $days, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $id = DB::table('subscription_alerts')->where('event_key', $eventKey)->value('id');
            foreach ($channels as $channel) {
                DB::table('alert_deliveries')->insertOrIgnore([
                    'subscription_alert_id' => $id, 'channel' => $channel,
                    'status' => $channel === 'web' ? 'sent' : 'pending',
                    'sent_at' => $channel === 'web' ? now() : null,
                ]);
            }

            return $inserted;
        });
    }

    /** Revalida el evento tanto al crear la entrega como antes de entregarla. */
    private function eligible(?Subscription $item, string $kind, CarbonImmutable $date, CarbonImmutable $today, int $lead, array $settings): bool
    {
        if (in_array($kind, ['weekly', 'monthly'], true)) {
            return $settings[$kind];
        }
        if (! $item) {
            return false;
        }
        $options = $this->preferences->forSubscription($item);

        return $options['enabled'] && in_array($lead, $options['days'] ?? $settings['days'], true)
            && $this->matches($item, $kind, $date, $today);
    }

    private function deliver(object $delivery, object $alert, ?User $user): string
    {
        if (! $user || $user->status !== AccountStatus::Active || ! $user->hasVerifiedEmail()) {
            return 'skipped';
        }
        $settings = $this->effectivePreferences($user, locked: true);
        if (! in_array($delivery->channel, $this->channels($user, $settings), true)) {
            return 'skipped';
        }

        $today = $this->recurrence->todayFor($user->timezone);
        $date = CarbonImmutable::parse($alert->event_date, $user->timezone);
        $item = Subscription::ownedBy($user)->withRenewalHistory()->find($alert->subscription_id);
        if ($date->lt($today) || ! $this->eligible($item, $alert->kind, $date, $today, (int) $alert->lead_days, $settings)) {
            return 'skipped';
        }
        $urls = AccountOrigin::urls();
        $url = $item ? $urls->route('subscriptions.show', $item) : $urls->route('dashboard');
        try {
            if ($delivery->channel === 'email') {
                Notification::sendNow($user, new SubscriptionReminder($alert->kind, $item?->name, $alert->event_date, $url));
            } elseif ($delivery->channel === 'telegram') {
                $this->telegram->notify($user, $alert->kind, $item?->name, $date, $url);
            } else {
                return 'skipped';
            }
        } catch (AlertDeliveryException $exception) {
            return $exception->outcome;
        } catch (UnexpectedResponseException $exception) {
            $status = (int) $exception->getCode();

            return $status >= 400 && $status < 500 ? 'retry' : ($status >= 500 ? 'failed' : 'uncertain');
        } catch (Throwable) {
            // El transporte puede haber aceptado el mensaje sin devolver confirmación.
            return 'uncertain';
        }

        return 'sent';
    }
}
