<?php

namespace App\Modules\Bookings\Services;

use App\Core\Exceptions\ConflictException;
use App\Core\Exceptions\ForbiddenException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Exceptions\ValidationException;
use App\Core\Support\Money;
use App\Core\Support\Transaction;
use App\Core\Tenancy\TenantContext;
use App\Modules\Bookings\Models\BookingPackageItemModel;
use App\Modules\Bookings\Models\BookingPackageModel;
use App\Modules\Customers\Services\CustomerService;
use App\Modules\Resources\Models\ResourceModel;
use App\Modules\Resources\Services\AvailabilityService;

/**
 * Booking packages offered on the public booking page (active + "public").
 *
 * The package price is the price: units × package price, where units follow
 * the pricing type (guests, hours, days, nights, or 1 for fixed). Components
 * linked to a resource or room type are reserved for the chosen dates, so
 * a request holds the real venue and rooms.
 *
 * A request creates one booking holding the linked components and, when
 * Finance is enabled, a quotation at the package price that is sent to the
 * customer straight away; accepting it in the portal confirms the booking.
 * Without Finance the booking follows the public booking policy.
 */
final class PublicPackageService
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AvailabilityService $availability,
        private readonly BookingService $bookings,
    ) {
    }

    /** Public-safe list of active, public packages. */
    public function list(): array
    {
        $this->assertEnabled();

        return array_map(fn ($p) => $this->present($p), PackageService::make()->all(true, true));
    }

    /**
     * Price and availability for dates and guests.
     *
     * @return array{package: array, units: int, unit_label: string, total: float, currency: string, available: bool, components: list<array>}
     */
    public function quote(string $id, array $data): array
    {
        $package = $this->package($id);
        [$start, $end, $guests] = $this->window($data);
        $units = $this->units($package, $start, $end, $guests);
        $components = [];
        foreach ($this->reservable($package, $start, $end) as $item) {
            $result = $this->availability->check($item['_resource'], $item['start'], $item['end'], $item['quantity']);
            $components[] = [
                'description' => $item['description'], 'available' => $result->isAvailable(),
                'reason' => $result->isAvailable() ? null : ($result->toArray()['reasons'][0]['message'] ?? 'Not available for these dates.'),
            ];
        }

        return [
            'package' => $this->present($package),
            'units' => $units,
            'unit_label' => $this->unitLabel($package['pricing_type'], $units),
            'total' => Money::amount(Money::cents($package['price']) * $units),
            'currency' => $package['currency'],
            'available' => array_filter($components, static fn ($c) => ! $c['available']) === [],
            'components' => $components,
        ];
    }

    /** Books the package: one booking for the linked components plus, with Finance, a sent quotation. */
    public function request(string $id, array $data, PublicBookingService $public): array
    {
        $options = $public->options();
        if (! $options['guest_checkout']) {
            throw new ForbiddenException('Guest checkout is not available for this organisation.', [], 'GUEST_CHECKOUT_DISABLED');
        }
        $quote = $this->quote($id, $data);
        if (! $quote['available']) {
            $missing = current(array_filter($quote['components'], static fn ($c) => ! $c['available']));
            throw new ConflictException(($missing['description'] ?? 'Part of this package') . ' is not available for these dates.', ['components' => $quote['components']], 'BOOKING_UNAVAILABLE');
        }
        $package = $this->package($id);
        [$start, $end, $guests] = $this->window($data);
        [$name, $email, $phone] = $public->contactDetails($data);
        $organisation = CustomerService::publicProfile((array) ($data['customer'] ?? []));
        $items = $this->reservable($package, $start, $end);
        $finance = service('moduleService')->isEnabled('finance', $this->context->requireTenantId());
        if ($items === [] && ! $finance) {
            throw new ValidationException('This package cannot be booked online yet. Please contact us.', ['package' => 'Nothing to reserve.']);
        }
        $title = trim((string) ($data['title'] ?? '')) ?: $package['name'] . ' for ' . ($organisation['organisation_name'] ?? $name);
        $notes = trim(implode("\n", array_filter([
            'Package: ' . $package['name'] . ' (' . $quote['units'] . ' ' . $quote['unit_label'] . ')',
            'Dates: ' . $start->format('j M Y H:i') . ' – ' . $end->format('j M Y H:i') . ', ' . $guests . ' guest' . ($guests === 1 ? '' : 's'),
            trim((string) ($data['notes'] ?? '')),
        ])));
        $source = \App\Modules\Marketplace\Services\MarketplaceReferral::isValid($this->context->requireTenantId(), $data['marketplace_ref'] ?? null) ? 'marketplace' : 'public_booking_page';
        [, $status, $hold] = $public->dispositionFor(array_column($items, '_resource'));

        [$booking, $quotation, $customer] = Transaction::run(function () use ($items, $finance, $package, $quote, $name, $email, $phone, $organisation, $title, $notes, $guests, $source, $status, $hold): array {
            $customer = (new CustomerService($this->context, service('audit')))->resolvePublic($name, $email, $phone, 'public_booking_page', $organisation);
            $booking = null;
            if ($items !== []) {
                $booking = $this->bookings->create([
                    'branch_id' => $items[0]['_resource']['branch_id'], 'customer_id' => $customer['id'], 'title' => $title,
                    'source' => $source, 'attendee_count' => $guests, 'notes' => $notes,
                    'items' => array_map(static fn ($i) => array_diff_key($i, ['_resource' => true]), $items),
                ]);
            }
            $quotation = null;
            if ($finance) {
                // Bookings never depend on Finance; this public flow uses it only when the tenant has it.
                $quotations = \App\Modules\Finance\Services\FinanceIntegration::quotations();
                $quotation = $quotations->create([
                    'customer_id' => $customer['id'], 'booking_id' => $booking['id'] ?? null, 'title' => $title, 'notes' => $notes,
                    'include_booking_lines' => false,
                    'items' => [['item_type' => 'package', 'reference_id' => $package['id'], 'quantity' => $quote['units']]],
                ]);
                // Sending also moves the booking to "quotation sent", re-checking availability under lock.
                $quotation = $quotations->send($quotation['id']);
                $booking = $booking !== null ? $this->bookings->find($booking['id']) : null;
            } else {
                $booking = $this->bookings->placePublic($booking['id'], $status, $hold);
            }

            return [$booking, $quotation, $customer];
        });

        $scope = $booking !== null ? 'booking:' . $booking['id'] : 'quotation:' . $quotation['id'];

        return [
            'booking_number' => $booking['booking_number'] ?? null,
            'quotation_number' => $quotation['quotation_number'] ?? null,
            'status' => $booking['status'] ?? 'quotation_sent',
            'package' => $package['name'],
            'currency' => $quote['currency'],
            'total' => (float) ($quotation['total'] ?? $quote['total']),
            'portal_url' => \App\Modules\Portal\Services\PortalAccessService::make()->linkFor($customer['id'], $scope),
        ];
    }

    // ---------------------------------------------------------------------

    private function package(string $id): array
    {
        $this->assertEnabled();
        $package = (new BookingPackageModel())->where('active', 1)->where('is_public', 1)->find($id) ?? throw new NotFoundException('Package not found.');
        $package['components'] = (new BookingPackageItemModel())->where('package_id', $id)->orderBy('sort_order')->findAll();

        return $package;
    }

    /** @return array{\DateTimeImmutable, \DateTimeImmutable, int} */
    private function window(array $data): array
    {
        $zone = new \DateTimeZone($this->context->tenant()['timezone'] ?? 'Africa/Maseru');
        $parse = static function (string $date, string $time, string $field) use ($zone): \DateTimeImmutable {
            $value = \DateTimeImmutable::createFromFormat('!Y-m-d H:i', $date . ' ' . $time, $zone);
            if ($value === false) {
                throw new ValidationException('Choose valid dates and times.', [$field => 'Invalid date or time.']);
            }

            return $value;
        };
        $start = $parse((string) ($data['start_date'] ?? ''), substr((string) ($data['start_time'] ?? '08:00'), 0, 5) ?: '08:00', 'start_date');
        $end = $parse((string) ($data['end_date'] ?? $data['start_date'] ?? ''), substr((string) ($data['end_time'] ?? '17:00'), 0, 5) ?: '17:00', 'end_date');
        if ($end <= $start) {
            throw new ValidationException('The end must be after the start.', ['end_date' => 'End must be after start.']);
        }
        if ($start < new \DateTimeImmutable('today', $zone)) {
            throw new ValidationException('Choose a date in the future.', ['start_date' => 'Date is in the past.']);
        }
        $guests = (int) ($data['guests'] ?? 0);
        if ($guests < 1 || $guests > 10000) {
            throw new ValidationException('Enter the number of guests.', ['guests' => 'Guests are required.']);
        }

        return [$start, $end, $guests];
    }

    private function units(array $package, \DateTimeImmutable $start, \DateTimeImmutable $end, int $guests): int
    {
        $days = (int) $start->setTime(0, 0)->diff($end->setTime(0, 0))->days;
        $units = match ($package['pricing_type']) {
            'per_person' => $guests,
            'per_hour' => (int) ceil(($end->getTimestamp() - $start->getTimestamp()) / 3600),
            'per_day' => $days + 1,
            'per_night' => max(1, $days),
            default => 1,
        };
        if ($package['pricing_type'] !== 'fixed' && $units < (int) $package['minimum_quantity']) {
            throw new ValidationException("{$package['name']} needs at least {$package['minimum_quantity']} " . $this->unitLabel($package['pricing_type'], 2) . '.', ['guests' => 'Below the package minimum.']);
        }

        return $units;
    }

    private function unitLabel(string $pricing, int $units): string
    {
        $one = $units === 1;

        return match ($pricing) {
            'per_person' => $one ? 'guest' : 'guests',
            'per_hour' => $one ? 'hour' : 'hours',
            'per_day' => $one ? 'day' : 'days',
            'per_night' => $one ? 'night' : 'nights',
            default => 'package',
        };
    }

    /**
     * Booking items for components linked to a bookable resource or room type,
     * with windows matching each resource's booking mode.
     */
    private function reservable(array $package, \DateTimeImmutable $start, \DateTimeImmutable $end): array
    {
        $items = [];
        foreach ($package['components'] as $component) {
            if (empty($component['reference_id'])) {
                continue;
            }
            $resourceId = match ($component['component_type']) {
                'resource', 'equipment' => $component['reference_id'],
                'room_type' => service('moduleService')->isEnabled('accommodation')
                    ? ((new \App\Modules\Accommodation\Models\RoomTypeModel())->find($component['reference_id'])['inventory_resource_id'] ?? null) : null,
                default => null,
            };
            $resource = $resourceId ? (new ResourceModel())->find($resourceId) : null;
            if ($resource === null || $resource['status'] !== 'active') {
                continue;
            }
            $dateOnly = in_array($resource['booking_mode'], ['nightly', 'daily', 'multi_day'], true);
            $endDate = $resource['booking_mode'] === 'nightly' && $end->format('Y-m-d') === $start->format('Y-m-d') ? $end->modify('+1 day') : $end;
            $items[] = [
                'resource_id' => $resource['id'],
                'description' => $component['description'],
                'start' => $dateOnly ? $start->format('Y-m-d') : $start->format('Y-m-d H:i:s'),
                'end' => $dateOnly ? $endDate->format('Y-m-d') : $end->format('Y-m-d H:i:s'),
                'quantity' => max(1, (int) $component['quantity']),
                '_resource' => $resource,
            ];
        }

        return $items;
    }

    private function present(array $package): array
    {
        return [
            'id' => $package['id'], 'name' => $package['name'], 'description' => $package['description'], 'package_type' => $package['package_type'],
            'pricing_type' => $package['pricing_type'], 'price' => (float) $package['price'], 'currency' => $package['currency'],
            'minimum_quantity' => (int) $package['minimum_quantity'],
            'components' => array_map(static fn ($c) => ['component_type' => $c['component_type'], 'description' => $c['description'], 'quantity' => (int) $c['quantity']], $package['components'] ?? []),
        ];
    }

    private function assertEnabled(): void
    {
        if (! service('featureService')->isEnabled('public_booking')) {
            throw new NotFoundException('Public booking is not available.');
        }
    }
}
