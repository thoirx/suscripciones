<?php
/* Nota de aprendizaje.
 * Convierte entre una cantidad de formulario, unidades monetarias menores enteras y su
 * presentación. La escala depende de la moneda.
 */

namespace App\Support;

use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class MoneyAmount
{
    public static function scale(string $currency): int
    {
        return $currency === 'JPY' ? 0 : 2;
    }

    /* Nota de aprendizaje.
     * Convierte la parte entera y la fracción textual en unidades menores con la escala de
     * la moneda, antes de operar con importes.
     */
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

    /**
     * Reparte unidades menores entre conceptos de una misma moneda para mostrar
     * el total exacto redondeado una sola vez. No altera los importes de cobro.
     *
     * Un total ya asignado permite conciliar las filas de un grupo con el reparto
     * que se hizo en el nivel superior.
     *
     * @param  array<int, BigRational>  $parts  Importes exactos por ID.
     * @return array<int, int> Importes conciliados, en el orden de entrada.
     */
    public static function reconcileRoundedParts(array $parts, ?int $assignedTotal = null): array
    {
        $total = BigRational::zero();
        $amounts = [];
        $remainders = [];
        foreach ($parts as $id => $part) {
            $total = $total->plus($part);
            $amounts[$id] = $part->toScale(0, RoundingMode::Floor)->toInt();
            $remainders[$id] = $part->minus($amounts[$id]);
        }

        $remaining = ($assignedTotal ?? $total->toScale(0, RoundingMode::HalfUp)->toInt()) - array_sum($amounts);
        if ($remaining === 0) {
            return $amounts;
        }

        // Los restos mayores reciben primero una unidad. Un empate se decide por
        // ID ascendente para que el resultado no dependa del orden de las filas.
        $ids = array_keys(array_filter($remainders, fn (BigRational $rest) => ! $rest->isZero()));
        if ($remaining < 0 || $remaining > count($ids)) {
            throw new InvalidArgumentException('El total asignado queda fuera del intervalo de los importes exactos.');
        }
        usort($ids, fn (int $a, int $b) => $remainders[$b]->compareTo($remainders[$a]) ?: $a <=> $b);
        foreach (array_slice($ids, 0, $remaining) as $id) {
            $amounts[$id]++;
        }

        return $amounts;
    }

    /* Nota de aprendizaje.
     * Presenta unidades menores de forma localizada mediante la convención monetaria usada
     * por la aplicación.
     */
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
