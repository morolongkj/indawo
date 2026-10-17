<?php

namespace App\Core\Support;

/**
 * Money arithmetic in integer cents so totals never drift through float
 * rounding. Amounts cross service boundaries as 2-dp floats.
 */
final class Money
{
    public static function cents(float|int|string|null $amount): int
    {
        return (int) round(((float) ($amount ?? 0)) * 100);
    }

    public static function amount(int $cents): float
    {
        return round($cents / 100, 2);
    }

    public static function round(float|int|string|null $amount): float
    {
        return self::amount(self::cents($amount));
    }

    /** Percentage of an amount in cents, rounded half-up to the cent. */
    public static function percentOf(int $cents, float $percentage): int
    {
        return (int) round($cents * $percentage / 100);
    }

    public static function format(float|int|string|null $amount, string $currency): string
    {
        $symbol = ['LSL' => 'M', 'ZAR' => 'R', 'USD' => '$', 'EUR' => '€', 'GBP' => '£', 'BWP' => 'P', 'SZL' => 'E'][$currency] ?? ($currency . ' ');

        return $symbol . number_format((float) $amount, 2);
    }
}
