<?php

namespace App\Modules\Finance\Services;

use App\Core\Exceptions\ValidationException;
use App\Core\Support\Money;

/**
 * Normalises commercial lines and computes totals in integer cents. The
 * server always recomputes subtotal/tax/total; client-supplied totals are
 * ignored.
 */
final class LineCalculator
{
    public const ITEM_TYPES = ['resource', 'accommodation', 'venue', 'catering', 'package', 'extra', 'equipment', 'service', 'ticket', 'custom'];
    private const MAX_LINES = 200;

    public function __construct(private readonly FinanceSettings $settings)
    {
    }

    /**
     * @return list<array> rows ready to insert (without parent id)
     */
    public function lines(mixed $input): array
    {
        if (! is_array($input) || $input === [] || count($input) > self::MAX_LINES) {
            throw new ValidationException('Add between 1 and ' . self::MAX_LINES . ' line items.', ['items' => 'Invalid number of line items.']);
        }

        $rows = [];
        foreach (array_values($input) as $index => $line) {
            $rows[] = $this->line(is_array($line) ? $line : [], $index);
        }

        return $rows;
    }

    public function line(array $line, int $index = 0): array
    {
        $key = "items.{$index}";
        $description = trim((string) ($line['description'] ?? ''));
        if ($description === '' || mb_strlen($description) > 255) {
            throw new ValidationException('Each line needs a description.', ["{$key}.description" => 'Description is required (max 255).']);
        }
        $type = (string) ($line['item_type'] ?? 'custom');
        if (! in_array($type, self::ITEM_TYPES, true)) {
            throw new ValidationException('Unknown line type.', ["{$key}.item_type" => 'Unknown line type.']);
        }
        $quantity = filter_var($line['quantity'] ?? 1, FILTER_VALIDATE_FLOAT);
        if ($quantity === false || $quantity <= 0 || $quantity > 1000000) {
            throw new ValidationException('Quantity must be positive.', ["{$key}.quantity" => 'Invalid quantity.']);
        }
        $unitPrice = filter_var($line['unit_price'] ?? null, FILTER_VALIDATE_FLOAT);
        if ($unitPrice === false || $unitPrice < 0 || $unitPrice > 100000000) {
            throw new ValidationException('Unit price must be zero or more.', ["{$key}.unit_price" => 'Invalid unit price.']);
        }
        $taxRate = array_key_exists('tax_rate', $line) && $line['tax_rate'] !== null && $line['tax_rate'] !== ''
            ? filter_var($line['tax_rate'], FILTER_VALIDATE_FLOAT)
            : $this->settings->taxRate();
        if ($taxRate === false || $taxRate < 0 || $taxRate > 100) {
            throw new ValidationException('Tax rate must be between 0 and 100.', ["{$key}.tax_rate" => 'Invalid tax rate.']);
        }

        $quantity = round($quantity, 2);
        $grossCents = (int) round(Money::cents($unitPrice) * $quantity);
        $discountCents = Money::cents($line['discount'] ?? 0);
        if ($discountCents < 0 || $discountCents > $grossCents) {
            throw new ValidationException('A discount cannot exceed the line amount.', ["{$key}.discount" => 'Invalid discount.']);
        }
        $netCents = $grossCents - $discountCents;
        if ($this->settings->pricesIncludeTax()) {
            $taxCents = $taxRate > 0 ? $netCents - (int) round($netCents / (1 + $taxRate / 100)) : 0;
            $subtotalCents = $netCents - $taxCents;
            $totalCents = $netCents;
        } else {
            $taxCents = Money::percentOf($netCents, $taxRate);
            $subtotalCents = $netCents;
            $totalCents = $netCents + $taxCents;
        }

        return [
            'item_type' => $type,
            'reference_type' => isset($line['reference_type']) ? mb_substr((string) $line['reference_type'], 0, 40) : null,
            'reference_id' => $line['reference_id'] ?? null,
            'description' => $description,
            'detail' => isset($line['detail']) && trim((string) $line['detail']) !== '' ? mb_substr(trim((string) $line['detail']), 0, 500) : null,
            'quantity' => $quantity,
            'unit' => isset($line['unit']) ? mb_substr((string) $line['unit'], 0, 30) : null,
            'unit_price' => Money::round($unitPrice),
            'discount' => Money::amount($discountCents),
            'tax_rate' => round($taxRate, 2),
            'tax' => Money::amount($taxCents),
            'subtotal' => Money::amount($subtotalCents),
            'total' => Money::amount($totalCents),
            'sort_order' => $index,
            'metadata' => is_array($line['metadata'] ?? null) ? $line['metadata'] : null,
        ];
    }

    /** Document totals from normalised lines. */
    public static function totals(array $lines): array
    {
        $sum = static fn (string $field): int => array_sum(array_map(static fn ($l) => Money::cents($l[$field]), $lines));

        return [
            'subtotal' => Money::amount($sum('subtotal')),
            'discount_total' => Money::amount($sum('discount')),
            'tax_total' => Money::amount($sum('tax')),
            'total' => Money::amount($sum('total')),
        ];
    }
}
