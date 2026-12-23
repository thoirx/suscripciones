<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;

class MoneyAmount
{
    public static function scale(string $currency): int
    {
        return $currency === 'JPY' ? 0 : 2;
    }

    public static function fromInput(string $literal, string $currency): int
    {
        $scale = self::scale($currency);
        $pattern = $scale === 0 ? '/\A[0-9]{1,9}\z/' : '/\A([0-9]{1,7})(?:[.,]([0-9]{1,2}))?\z/';
        if (! preg_match($pattern, trim($literal), $parts)) {
            throw ValidationException::withMessages(['amount' => __('subscriptions.amount_invalid')]);
        }

        return $scale === 0 ? (int) $parts[0] : ((int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '', 2, '0'));
    }

    public static function input(int $minor, string $currency): string
    {
        return self::scale($currency) === 0
            ? (string) $minor
            : sprintf('%d.%02d', intdiv($minor, 100), $minor % 100);
    }

    public static function display(int $minor, string $currency): string
    {
        $spanish = app()->getLocale() === 'es';
        $scale = self::scale($currency);
        $factor = 10 ** $scale;
        $absolute = abs($minor);
        $amount = number_format(intdiv($absolute, $factor), 0, '.', $spanish ? '.' : ',');
        if ($scale > 0) {
            $amount .= ($spanish ? ',' : '.').str_pad((string) ($absolute % $factor), $scale, '0', STR_PAD_LEFT);
        }

        $symbol = match ($currency) {
            'EUR' => '€',
            'USD' => 'US$',
            'GBP' => '£',
            'JPY' => '¥',
            'CAD' => 'CA$',
            'AUD' => 'AU$',
            default => null,
        };
        $formatted = $symbol === null || $spanish ? $amount.' '.($symbol ?? $currency) : $symbol.$amount;

        return ($minor < 0 ? '−' : '').$formatted;
    }
}
