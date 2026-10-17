<?php

namespace App\Modules\Catering\Services;

use App\Core\Exceptions\ValidationException;
use App\Core\Support\Money;

/**
 * Catering price rules:
 *   fixed       unit price once
 *   per_person  unit price × guests
 *   per_serving unit price × servings
 *   per_day     unit price × days
 *   custom      staff-quoted unit price × quantity
 */
final class CateringPricing
{
    public static function totalCents(string $pricingType, float $unitPrice, int $quantity, int $days): int
    {
        $unit = Money::cents($unitPrice);

        return match ($pricingType) {
            'fixed' => $unit,
            'per_person', 'per_serving', 'custom' => $unit * $quantity,
            'per_day' => $unit * max(1, $days),
            default => throw new ValidationException('Unknown pricing type.', ['pricing_type' => 'Unknown pricing type.']),
        };
    }
}
