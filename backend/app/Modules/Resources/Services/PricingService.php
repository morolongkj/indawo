<?php

namespace App\Modules\Resources\Services;

use App\Core\Exceptions\NotFoundException;
use App\Core\Tenancy\TenantContext;
use App\Modules\Resources\Availability\Window;
use App\Modules\Resources\Models\PriceRuleModel;
use App\Modules\Resources\Models\ResourceModel;
use DateTimeImmutable;

/**
 * Pricing basics for a resource booking. The base price is per unit of the
 * booking mode:
 *
 *   hourly / flexible : per hour (pro-rated to the minute)
 *   daily / multi_day : per day
 *   nightly           : per night
 *   quantity          : per unit per day (e.g. 300 chairs × 1 day)
 *
 * Price rules adjust the price per calendar day (weekend, seasonal …): the
 * highest-priority active rule matching the date and weekday wins.
 * Later phases (rate plans, packages, taxes) build on this.
 */
final class PricingService
{
    public function __construct(private readonly TenantContext $context)
    {
    }

    public function quote(string|array $resource, string $start, string $end, int $quantity = 1): array
    {
        $resource = is_array($resource) ? $resource : ((new ResourceModel())->find($resource) ?? throw new NotFoundException('Resource not found.'));
        $window   = Window::forResource($resource, $start, $end);
        $rules    = (new PriceRuleModel())->where('resource_id', $resource['id'])->where('is_active', 1)
            ->orderBy('priority', 'desc')->orderBy('created_at', 'desc')->findAll();
        $base     = (float) $resource['price'];

        $lines = [];
        foreach ($this->segments($resource, $window, max(1, $quantity)) as [$date, $units]) {
            [$unitPrice, $rule] = $this->priceFor($date, $base, $rules);
            $lines[] = [
                'date'       => $date->format('Y-m-d'),
                'units'      => round($units, 4),
                'unit_price' => round($unitPrice, 2),
                'amount'     => round($units * $unitPrice, 2),
                'rule'       => $rule,
            ];
        }

        $subtotal = round(array_sum(array_column($lines, 'amount')), 2);

        return [
            'resource_id' => $resource['id'],
            'currency'    => $resource['currency'] ?: ($this->context->tenant()['currency'] ?? null),
            'unit'        => $this->unitLabel($resource['booking_mode']),
            'window'      => $window->toArray(),
            'quantity'    => max(1, $quantity),
            'base_price'  => $base,
            'lines'       => $lines,
            'subtotal'    => $subtotal,
            'deposit'     => round(min((float) $resource['deposit'], $subtotal ?: (float) $resource['deposit']), 2),
            'total'       => $subtotal,
        ];
    }

    /**
     * Chargeable units per calendar day.
     *
     * @return list<array{DateTimeImmutable, float}>
     */
    private function segments(array $resource, Window $window, int $quantity): array
    {
        $out = [];
        switch ($resource['booking_mode']) {
            case 'nightly':
                for ($night = $window->start->setTime(0, 0), $i = 0; $i < $window->units; $i++, $night = $night->modify('+1 day')) {
                    $out[] = [$night, 1.0 * $quantity];
                }
                break;

            case 'daily':
            case 'multi_day':
            case 'quantity':
                for ($day = $window->start->setTime(0, 0); $day < $window->end; $day = $day->modify('+1 day')) {
                    $out[] = [$day, 1.0 * $quantity];
                }
                break;

            default: // hourly / flexible: hours per day segment
                for ($day = $window->start->setTime(0, 0); $day < $window->end; $day = $day->modify('+1 day')) {
                    $segStart = max($window->start, $day);
                    $segEnd   = min($window->end, $day->modify('+1 day'));
                    $hours    = ($segEnd->getTimestamp() - $segStart->getTimestamp()) / 3600;
                    if ($hours > 0) {
                        $out[] = [$day, $hours * $quantity];
                    }
                }
        }

        return $out;
    }

    /** @return array{float, ?string} */
    private function priceFor(DateTimeImmutable $date, float $base, array $rules): array
    {
        $ymd     = $date->format('Y-m-d');
        $weekday = (int) $date->format('N');

        foreach ($rules as $rule) {
            if ($rule['starts_on'] !== null && $ymd < $rule['starts_on']) {
                continue;
            }
            if ($rule['ends_on'] !== null && $ymd > $rule['ends_on']) {
                continue;
            }
            $days = $rule['days_of_week'] ?? [];
            if ($days !== [] && ! in_array($weekday, array_map('intval', $days), true)) {
                continue;
            }

            $price = $rule['rule_type'] === 'percentage'
                ? $base * (1 + (float) $rule['value'] / 100)
                : (float) $rule['value'];

            return [max(0.0, $price), $rule['name']];
        }

        return [$base, null];
    }

    private function unitLabel(string $mode): string
    {
        return match ($mode) {
            'hourly', 'flexible' => 'hour',
            'daily', 'multi_day' => 'day',
            'nightly'            => 'night',
            'quantity'           => 'unit per day',
            default              => 'unit',
        };
    }
}
