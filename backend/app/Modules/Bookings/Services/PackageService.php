<?php

namespace App\Modules\Bookings\Services;

use App\Core\Exceptions\NotFoundException;
use App\Core\Exceptions\ValidationException;
use App\Core\Support\Money;
use App\Core\Support\Transaction;
use App\Modules\Bookings\Models\BookingPackageItemModel;
use App\Modules\Bookings\Models\BookingPackageModel;

/**
 * Reusable commercial packages (Wedding, Conference, Retreat, ...). A
 * package bundles components and carries one server-side price; it is
 * added to quotations as a single priced line listing what is included.
 */
final class PackageService
{
    public static function make(): self
    {
        return new self();
    }

    public function all(bool $activeOnly = false, bool $publicOnly = false): array
    {
        $model = new BookingPackageModel();
        if ($activeOnly) {
            $model->where('active', 1);
        }
        if ($publicOnly) {
            $model->where('is_public', 1);
        }
        $packages = $model->orderBy('package_type')->orderBy('name')->findAll();
        $items = $packages === [] ? [] : (new BookingPackageItemModel())->whereIn('package_id', array_column($packages, 'id'))->orderBy('sort_order')->findAll();

        return array_map(static fn ($p) => [...array_diff_key($p, ['deleted_at' => 1]), 'components' => array_values(array_filter($items, static fn ($i) => $i['package_id'] === $p['id']))], $packages);
    }

    public function find(string $id): array
    {
        return current(array_filter($this->all(), static fn ($p) => $p['id'] === $id)) ?: throw new NotFoundException('Package not found.');
    }

    public function save(array $data, ?string $id = null): array
    {
        $row = array_intersect_key($data, array_flip(['name', 'description', 'package_type', 'pricing_type', 'minimum_quantity']));
        foreach (['is_public', 'active'] as $flag) {
            if (array_key_exists($flag, $data)) {
                $row[$flag] = filter_var($data[$flag], FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
            }
        }
        if (array_key_exists('price', $data)) {
            $row['price'] = Money::round($data['price']);
        }

        $id = Transaction::run(function () use ($row, $id, $data): string {
            if ($id !== null) {
                (new BookingPackageModel())->find($id) ?? throw new NotFoundException('Package not found.');
                (new BookingPackageModel())->update($id, $row);
            } else {
                $row['currency'] = service('tenantContext')->tenant()['currency'] ?? 'LSL';
                $id = (new BookingPackageModel())->create($row);
            }
            if (array_key_exists('components', $data) && is_array($data['components'])) {
                (new BookingPackageItemModel())->where('package_id', $id)->delete();
                foreach (array_values($data['components']) as $i => $c) {
                    $type = (string) ($c['component_type'] ?? '');
                    $description = trim((string) ($c['description'] ?? ''));
                    if (! in_array($type, BookingPackageItemModel::COMPONENT_TYPES, true) || $description === '') {
                        throw new ValidationException('Each component needs a type and description.', ["components.{$i}" => 'Type and description are required.']);
                    }
                    $reference = $this->reference($type, $c['reference_id'] ?? null, $i);
                    (new BookingPackageItemModel())->insert([
                        'package_id' => $id, 'component_type' => $type, 'reference_id' => $reference,
                        'description' => mb_substr($description, 0, 255), 'quantity' => max(1, (int) ($c['quantity'] ?? 1)),
                        'notes' => isset($c['notes']) ? mb_substr((string) $c['notes'], 0, 500) : null, 'sort_order' => $i,
                    ]);
                }
            }

            return $id;
        });
        service('audit')->log('booking_package.saved', 'booking_package', $id, null, array_intersect_key($row, array_flip(['name', 'pricing_type', 'price'])));

        return $this->find($id);
    }

    /**
     * A component may point at the real thing it includes (a resource, room
     * type or meal package) so public package requests can reserve it. The
     * reference must exist in this organisation.
     */
    private function reference(string $type, mixed $id, int $index): ?string
    {
        if ($id === null || $id === '') {
            return null;
        }
        $model = match ($type) {
            'resource', 'equipment' => new \App\Modules\Resources\Models\ResourceModel(),
            'room_type' => service('moduleService')->isEnabled('accommodation') ? new \App\Modules\Accommodation\Models\RoomTypeModel() : null,
            'meal_package' => service('moduleService')->isEnabled('catering') ? new \App\Modules\Catering\Models\MealPackageModel() : null,
            default => null,
        };
        if ($model === null || $model->find((string) $id) === null) {
            throw new ValidationException('The linked item was not found.', ["components.{$index}.reference_id" => 'Unknown item.']);
        }

        return (string) $id;
    }

    /**
     * Replaces client-supplied pricing on package lines with the package's
     * own price. Quantity is the billable unit count (guests, nights, ...).
     */
    public function resolveLines(array $lines): array
    {
        foreach ($lines as $i => $line) {
            if (! is_array($line) || ($line['item_type'] ?? null) !== 'package') {
                continue;
            }
            if (empty($line['reference_id'])) {
                throw new ValidationException('Choose a package.', ["items.{$i}.reference_id" => 'Package is required.']);
            }
            $package = (new BookingPackageModel())->where('active', 1)->find((string) $line['reference_id'])
                ?? throw new ValidationException('Unknown package.', ["items.{$i}.reference_id" => 'Unknown package.']);
            $quantity = $package['pricing_type'] === 'fixed' ? 1 : max(1, (int) ($line['quantity'] ?? 1));
            if ($package['pricing_type'] !== 'fixed' && $quantity < (int) $package['minimum_quantity']) {
                throw new ValidationException("{$package['name']} requires at least {$package['minimum_quantity']}.", ["items.{$i}.quantity" => 'Below the package minimum.']);
            }
            $components = array_column((new BookingPackageItemModel())->where('package_id', $package['id'])->orderBy('sort_order')->findAll(), 'description');
            $lines[$i] = [
                ...$line,
                'reference_type' => 'booking_package',
                'description' => trim((string) ($line['description'] ?? '')) ?: $package['name'],
                'detail' => $components === [] ? null : 'Includes: ' . mb_substr(implode(', ', $components), 0, 480),
                'quantity' => $quantity,
                'unit' => $package['pricing_type'],
                'unit_price' => (float) $package['price'],
            ];
        }

        return $lines;
    }
}
