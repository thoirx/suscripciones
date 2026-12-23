<?php

namespace App\Services;

use App\Enums\AccountStatus;
use App\Models\Subscription;
use App\Models\User;
use App\Notifications\SubscriptionReminder;
use App\Support\AccountOrigin;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;
use Throwable;

class SubscriptionAlerts
{
    public function __construct(private AlertPreferences $preferences, private Recurrence $recurrence) {}

    public function generate(): int
    {
        $created = 0;
        User::query()->where('status', AccountStatus::Active->value)->whereNotNull('email_verified_at')->chunkById(100,
            function ($users) use (&$created): void {
                foreach ($users as $user) {
                    $today = $this->recurrence->todayFor($user->timezone);
                    $preferences = $this->preferences->forUser($user);
                    $channels = array_filter(AlertPreferences::CHANNELS, fn ($name) => $preferences[$name]);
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
        $ids = DB::table('alert_deliveries')->whereIn('status', ['pending', 'retry'])
            ->where(fn ($query) => $query->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now()))
            ->orderBy('id')->limit($limit)->pluck('id');
        $results = [];
        foreach ($ids as $id) {
            $claim = DB::table('alert_deliveries')->where('id', $id)->whereIn('status', ['pending', 'retry'])
                ->where(fn ($query) => $query->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now()))
                ->update(['status' => 'sending', 'attempts' => DB::raw('attempts + 1'), 'claimed_at' => now()]);
            if ($claim !== 1) continue;

            $delivery = DB::table('alert_deliveries')->find($id);
            $status = $this->deliver($delivery);
            if ($status === 'retry' && $delivery->attempts >= 3) $status = 'failed';
            DB::table('alert_deliveries')->where('id', $id)->where('status', 'sending')->update([
                'status' => $status, 'claimed_at' => null,
                'sent_at' => $status === 'sent' ? now() : null,
                'next_attempt_at' => $status === 'retry' ? now()->addMinutes(5 * $delivery->attempts) : null,
            ]);
            $results[$status] = ($results[$status] ?? 0) + 1;
        }

        return $results;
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

    private function deliver(object $delivery): string
    {
        $alert = DB::table('subscription_alerts')->find($delivery->subscription_alert_id);
        if (! $alert) return 'skipped';
        $user = User::find($alert->user_id);
        if (! $user || $user->status !== AccountStatus::Active || ! $user->hasVerifiedEmail()) return 'skipped';
        $settings = $this->preferences->forUser($user);
        if (! ($settings[$delivery->channel] ?? false)) return 'skipped';

        $today = $this->recurrence->todayFor($user->timezone);
        $date = CarbonImmutable::parse($alert->event_date, $user->timezone);
        if ($date->lt($today)) return 'skipped';
        $item = Subscription::ownedBy($user)->withRenewalHistory()->find($alert->subscription_id);
        if (in_array($alert->kind, ['weekly', 'monthly'], true)) {
            if (! $settings[$alert->kind]) return 'skipped';
        } else {
            if (! $item) return 'skipped';
            $options = $this->preferences->forSubscription($item);
            if (! $options['enabled'] || ! in_array((int) $alert->lead_days, $options['days'] ?? $settings['days'], true)
                || ! $this->matches($item, $alert->kind, $date, $today)) return 'skipped';
        }
        $urls = AccountOrigin::urls();
        $url = $item ? $urls->route('subscriptions.show', $item) : $urls->route('dashboard');
        try {
            if ($delivery->channel === 'email') {
                Notification::sendNow($user, new SubscriptionReminder($alert->kind, $item?->name, $alert->event_date, $url));
            } elseif ($delivery->channel === 'telegram' && config('alerts.telegram.enabled')) {
                app(TelegramAlerts::class)->notify($user, $alert->kind, $item?->name, $date, $url);
            } else {
                return 'skipped';
            }
        } catch (AlertDeliveryException $exception) {
            return $exception->outcome;
        } catch (UnexpectedResponseException $exception) {
            $status = (int) $exception->getCode();

            return $status >= 400 && $status < 500 ? 'retry' : ($status >= 500 ? 'failed' : 'uncertain');
        } catch (Throwable) {
            // A transport may have accepted the message without returning a receipt.
            return 'uncertain';
        }

        return 'sent';
    }
}
