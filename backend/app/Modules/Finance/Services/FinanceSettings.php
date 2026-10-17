<?php

namespace App\Modules\Finance\Services;

use App\Core\Exceptions\ValidationException;
use App\Core\Support\Money;

/** Typed access to the tenant's Finance module configuration. */
final class FinanceSettings
{
    public const DEPOSIT_POLICIES = ['none', 'resource', 'fixed', 'percentage', 'full'];

    public function __construct(private readonly array $config)
    {
    }

    public static function current(): self
    {
        $context = service('tenantContext');

        return new self(service('moduleService')->configuration($context->requireTenantId(), 'finance'));
    }

    public static function defaults(): array
    {
        return [
            'deposit_policy' => 'percentage',
            'deposit_value' => 50,
            'payment_terms_days' => 7,
            'default_tax_rate' => 0,
            'tax_label' => 'VAT',
            'prices_include_tax' => false,
            'quotation_validity_days' => 14,
            'confirm_booking_on_deposit' => true,
            'auto_invoice_on_quotation_acceptance' => true,
            'quotation_terms' => 'This quotation is valid until the date shown. Resources are only reserved once the booking is confirmed.',
            'invoice_terms' => 'Payment is due by the date shown. Please quote the invoice number as your payment reference.',
            'invoice_footer' => '',
        ];
    }

    /** Validates and normalises a settings update. */
    public static function normalise(array $input): array
    {
        $out = [];
        if (array_key_exists('deposit_policy', $input)) {
            if (! in_array($input['deposit_policy'], self::DEPOSIT_POLICIES, true)) {
                throw new ValidationException('Unknown deposit policy.', ['deposit_policy' => 'Unknown deposit policy.']);
            }
            $out['deposit_policy'] = $input['deposit_policy'];
        }
        foreach (['deposit_value' => [0, 100000000], 'default_tax_rate' => [0, 100]] as $key => [$min, $max]) {
            if (array_key_exists($key, $input)) {
                $value = (float) $input[$key];
                if ($value < $min || $value > $max) {
                    throw new ValidationException('Invalid value.', [$key => "Must be between {$min} and {$max}."]);
                }
                $out[$key] = $value;
            }
        }
        foreach (['payment_terms_days' => [0, 365], 'quotation_validity_days' => [1, 365]] as $key => [$min, $max]) {
            if (array_key_exists($key, $input)) {
                $out[$key] = max($min, min($max, (int) $input[$key]));
            }
        }
        foreach (['prices_include_tax', 'confirm_booking_on_deposit', 'auto_invoice_on_quotation_acceptance'] as $key) {
            if (array_key_exists($key, $input)) {
                $out[$key] = filter_var($input[$key], FILTER_VALIDATE_BOOLEAN);
            }
        }
        foreach (['tax_label' => 30, 'quotation_terms' => 5000, 'invoice_terms' => 5000, 'invoice_footer' => 1000] as $key => $length) {
            if (array_key_exists($key, $input)) {
                $out[$key] = mb_substr(trim((string) $input[$key]), 0, $length);
            }
        }
        if (($out['deposit_policy'] ?? null) === 'percentage' && ($out['deposit_value'] ?? 0) > 100) {
            throw new ValidationException('A percentage deposit cannot exceed 100%.', ['deposit_value' => 'Must be 100 or less.']);
        }

        return $out;
    }

    public function get(string $key): mixed
    {
        return $this->config[$key] ?? self::defaults()[$key] ?? null;
    }

    public function taxRate(): float
    {
        return (float) $this->get('default_tax_rate');
    }

    public function pricesIncludeTax(): bool
    {
        return (bool) $this->get('prices_include_tax');
    }

    /**
     * Deposit due for a document total.
     *
     * @param int $resourceDepositCents deposit already defined on the booked resources
     */
    public function depositCents(int $totalCents, int $resourceDepositCents = 0): int
    {
        $value = (float) $this->get('deposit_value');
        $deposit = match ($this->get('deposit_policy')) {
            'fixed' => Money::cents($value),
            'percentage' => Money::percentOf($totalCents, min(100, $value)),
            'full' => $totalCents,
            'resource' => $resourceDepositCents,
            default => 0,
        };

        return max(0, min($totalCents, $deposit));
    }
}
