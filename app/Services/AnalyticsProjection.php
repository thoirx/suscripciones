<?php

namespace App\Services;

use App\Support\MoneyAmount;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;

/** Prepara el mapa y los escenarios a partir del mismo grupo del Resumen. */
class AnalyticsProjection
{
    /** Agrupa las filas conciliadas por identidad de catálogo. Cada servicio personal conserva su ID. */
    public function spendingMap(array $categories): array
    {
        $services = [];
        foreach ($categories as $category) {
            foreach ($category['entries'] as $entry) {
                $item = $entry['item'];
                $service = $item->catalogService;
                $key = $service ? 'catalog-'.$service->id : 'subscription-'.$item->id;
                $services[$key] ??= [
                    'key' => $key, 'name' => $service?->name ?? $item->name, 'service' => $service,
                    'slug' => $category['slug'], 'amount' => 0, 'entries' => [],
                ];
                $services[$key]['amount'] += $entry['amount'];
                $services[$key]['entries'][] = $entry;
            }
        }

        $services = array_values(array_filter($services, fn (array $service) => $service['amount'] > 0));
        usort($services, fn (array $a, array $b) => [$b['amount'], $a['key']] <=> [$a['amount'], $b['key']]);
        $largest = array_slice($services, 0, 12);

        return $this->placeBubbles($largest);
    }

    /** Cada posición del deslizador usa el equivalente anual una sola vez, redondeado en unidades menores. */
    public function scenarios(int $annual, string $currency): array
    {
        $values = [];
        foreach (range(0, 100, 5) as $rate) {
            $minor = BigRational::of($annual)->multipliedBy($rate)->dividedBy(100)
                ->toScale(0, RoundingMode::HalfUp)->toInt();
            $values[$rate] = ['minor' => $minor, 'display' => MoneyAmount::display($minor, $currency)];
        }

        return $values;
    }

    /** Reproduce el empaquetado del prototipo. Las fracciones en este método solo dibujan posiciones. */
    private function placeBubbles(array $services): array
    {
        if ($services === []) {
            return ['items' => [], 'width' => 0, 'height' => 0];
        }

        $placed = [];
        $maximum = $services[0]['amount'];
        foreach ($services as $item) {
            // La raíz conserva la relación de áreas; el radio base hace legible el importe pequeño.
            $radius = 28 + 38 * sqrt($item['amount'] / $maximum);
            $best = $this->nextPosition($placed, $radius);
            $placed[] = [...$item, 'radius' => $radius, ...$best];
        }

        $left = min(array_map(fn (array $item) => $item['x'] - $item['radius'], $placed));
        $top = min(array_map(fn (array $item) => $item['y'] - $item['radius'], $placed));
        $width = max(array_map(fn (array $item) => $item['x'] + $item['radius'], $placed)) - $left;
        $height = max(array_map(fn (array $item) => $item['y'] + $item['radius'], $placed)) - $top;

        foreach ($placed as &$item) {
            $center = ($item['x'] - $left) / $width;
            $item['left'] = round(100 * ($item['x'] - $item['radius'] - $left) / $width, 5);
            $item['top'] = round(100 * ($item['y'] - $item['radius'] - $top) / $height, 5);
            $item['width'] = round(200 * $item['radius'] / $width, 5);
            $item['align'] = $center > .74 ? 'right' : ($center < .26 ? 'left' : 'center');
            $item['tip_below'] = $item['y'] < 0;
        }
        unset($item);

        return ['items' => $placed, 'width' => round($width, 5), 'height' => round($height, 5)];
    }

    private function nextPosition(array $placed, float $radius): array
    {
        if ($placed === []) {
            return ['x' => 0.0, 'y' => 0.0];
        }

        $best = ['x' => 0.0, 'y' => 0.0];
        $score = INF;
        foreach ($placed as $neighbor) {
            $distance = $radius + $neighbor['radius'] + 7;
            for ($step = 0; $step < 90; $step++) {
                $angle = $step * M_PI / 45;
                $x = $neighbor['x'] + $distance * cos($angle);
                $y = $neighbor['y'] + $distance * sin($angle);
                $candidate = (abs($x) + $radius) ** 2 + 3.3 * (abs($y) + $radius) ** 2;
                if ($candidate >= $score) {
                    continue;
                }

                foreach ($placed as $other) {
                    if (hypot($other['x'] - $x, $other['y'] - $y) < $radius + $other['radius'] + 6.9) {
                        continue 2;
                    }
                }
                $best = ['x' => $x, 'y' => $y];
                $score = $candidate;
            }
        }

        // Una tangencia en el extremo derecho siempre deja libre el área del círculo.
        if ($score === INF) {
            $right = max(array_map(fn (array $item) => $item['x'] + $item['radius'], $placed));
            return ['x' => $right + $radius + 7, 'y' => 0.0];
        }

        return $best;
    }
}
