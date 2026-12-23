<?php

namespace App\Services;

use App\Models\Subscription;
use Brick\Math\BigRational;
use Carbon\CarbonImmutable;
use Generator;

class Recurrence
{
    public const UNITS = ['day', 'week', 'month', 'year'];

    public function occurrence(CarbonImmutable $anchor, string $unit, int $interval, int $step): CarbonImmutable
    {
        $distance = $interval * $step;

        return match ($unit) {
            'day' => $anchor->addDays($distance),
            'week' => $anchor->addWeeks($distance),
            'month' => $anchor->addMonthsNoOverflow($distance),
            'year' => $anchor->addYearsNoOverflow($distance),
        };
    }

    public function next(Subscription $subscription, CarbonImmutable $from): ?CarbonImmutable
    {
        foreach ($this->dates($subscription, $from, $from->max($subscription->anchor_date)->addYearsNoOverflow(100)) as $date) {
            return $date;
        }

        return null;
    }

    public function dates(Subscription $subscription, CarbonImmutable $from, CarbonImmutable $until): Generator
    {
        if (! $subscription->auto_renew) {
            return;
        }
        // Billing dates are civil dates. Compare at the anchor timezone without converting the day.
        $anchor = $subscription->anchor_date;
        $from = CarbonImmutable::parse($from->toDateString(), $anchor->timezone);
        $until = CarbonImmutable::parse($until->toDateString(), $anchor->timezone);
        if ($subscription->status !== 'active') {
            if (! $subscription->state_date) {
                return;
            }
            $until = $until->min($subscription->state_date->subDay());
        }
        if ($subscription->end_date) {
            $until = $until->min($subscription->end_date->subDay());
        }

        $schedule = $subscription->renewalSchedule();
        $from = $from->max($anchor);
        if ($schedule['resumed_on']) {
            $from = $from->max(CarbonImmutable::parse($schedule['resumed_on'], $anchor->timezone));
        }
        if ($from->gt($until)) {
            return;
        }

        $paidDate = $schedule['paid_anchor'];
        $exception = $schedule['override'] ?? $schedule['legacy_date'];
        if (! $exception && $schedule['resumed_on']) {
            $exception = $subscription->resume_date?->toDateString();
        }
        if ($exception) {
            $date = CarbonImmutable::parse($exception, $anchor->timezone);
            if ($date->betweenIncluded($from, $until) && $date->toDateString() !== $paidDate) {
                yield $date;
            }
            $from = $from->max($date->addDay());
        }
        if ($from->gt($until)) {
            return;
        }

        $interval = $subscription->frequency_interval;
        $span = match ($subscription->frequency_unit) {
            'day' => (int) $anchor->diffInDays($from),
            'week' => intdiv((int) $anchor->diffInDays($from), 7),
            'month' => ($from->year - $anchor->year) * 12 + $from->month - $anchor->month,
            'year' => $from->year - $anchor->year,
        };

        for ($step = max(0, intdiv($span, $interval)); ; $step++) {
            $date = $this->occurrence($anchor, $subscription->frequency_unit, $interval, $step);
            if ($date->gt($until)) {
                break;
            }
            if ($date->gte($from) && $date->toDateString() !== $paidDate) {
                yield $date;
            }
        }
    }

    public function resumeSuggestion(Subscription $subscription, CarbonImmutable $today): ?CarbonImmutable
    {
        $active = clone $subscription;
        $active->fill(['status' => 'active', 'state_date' => null, 'resume_date' => null]);
        $schedule = $active->renewalSchedule();
        $schedule['legacy_date'] = null;
        $schedule['resumed_on'] = null;
        $active->setRenewalSchedule($schedule);

        return $this->canResume($subscription, $today) ? $this->next($active, $today) : null;
    }

    public function canResume(Subscription $subscription, CarbonImmutable $today): bool
    {
        $first = $subscription->auto_renew
            ? max($today->toDateString(), $subscription->anchor_date->toDateString())
            : $today->toDateString();

        return ! $subscription->end_date || $first < $subscription->end_date->toDateString();
    }

    public function missingReason(Subscription $subscription, CarbonImmutable $today, ?CarbonImmutable $until = null): string
    {
        if ($subscription->status === 'paused') {
            return 'renewal_paused';
        }
        if ($subscription->end_date && $subscription->end_date->toDateString() <= $today->toDateString()) {
            return 'renewal_ended';
        }
        if (! $subscription->auto_renew) {
            return 'renewal_disabled';
        }
        if ($subscription->status !== 'active') {
            return 'no_renewal';
        }
        if ($until && $subscription->anchor_date->toDateString() > $until->toDateString()) {
            return 'renewal_outside_horizon';
        }

        return $this->next($subscription, $today) !== null ? 'renewal_outside_horizon'
            : ($subscription->end_date ? 'renewal_exclusive_end' : 'no_renewal');
    }

    public function annualEquivalent(Subscription $subscription): BigRational
    {
        $factor = match ($subscription->frequency_unit) {
            'day' => 365, 'week' => 52, 'month' => 12, 'year' => 1,
        };

        return BigRational::of($subscription->amount_minor)->multipliedBy($factor)->dividedBy($subscription->frequency_interval);
    }

    public function todayFor(string $timezone): CarbonImmutable
    {
        return CarbonImmutable::today($timezone);
    }
}
