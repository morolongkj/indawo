<?php

namespace App\Modules\Bookings\Services;

use App\Core\Exceptions\ForbiddenException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Exceptions\ValidationException;
use App\Core\Tenancy\TenantContext;
use App\Modules\Customers\Models\CustomerModel;
use App\Modules\Customers\Services\CustomerService;
use App\Modules\Resources\Models\ResourceModel;
use App\Modules\Resources\Services\AvailabilityService;
use App\Modules\Resources\Services\PricingService;

/** Anonymous, tenant-resolved booking facade with a deliberately small public surface. */
final class PublicBookingService
{
    public const POLICIES = ['instant_confirmation', 'manual_approval', 'quotation_required', 'deposit_required', 'full_payment_required'];

    public function __construct(
        private readonly TenantContext $context,
        private readonly AvailabilityService $availability,
        private readonly PricingService $pricing,
        private readonly BookingService $bookings,
    ) {
    }

    public function options(): array
    {
        $this->assertEnabled();
        $configuration = service('moduleService')->configuration($this->context->requireTenantId(), 'bookings');

        return [
            'policy' => $this->policy($configuration['public_policy'] ?? null),
            'guest_checkout' => service('featureService')->isEnabled('guest_checkout'),
            'currency' => $this->context->tenant()['currency'] ?? 'LSL',
        ];
    }

    public function availability(string $resourceId, string $start, string $end, int $quantity): array
    {
        $resource = $this->publicResource($resourceId);
        $result = $this->availability->check($resource, $start, $end, $quantity)->toArray();
        // Public callers need the outcome, not internal booking references or labels.
        $result['conflicts'] = [];

        return $result;
    }

    public function quote(string $resourceId, string $start, string $end, int $quantity): array
    {
        return $this->pricing->quote($this->publicResource($resourceId), $start, $end, $quantity);
    }

    public function request(array $data): array
    {
        $options = $this->options();
        if (! $options['guest_checkout']) {
            throw new ForbiddenException('Guest checkout is not available for this organisation.', [], 'GUEST_CHECKOUT_DISABLED');
        }
        $items = $this->items($data['items'] ?? null);
        [$name, $email, $phone] = $this->contact($data);
        $organisation = CustomerService::publicProfile((array) $data['customer']);
        [$policy, $status, $hold] = $this->disposition(array_column($items, '_resource'));

        $db = db_connect();
        $db->transException(true)->transStart();
        try {
            $customer = (new CustomerService($this->context, service('audit')))->resolvePublic($name, $email, $phone, 'public_booking_page', $organisation);
            $title = trim((string) ($data['title'] ?? '')) ?: 'Online booking for ' . ($organisation['organisation_name'] ?? $name);
            $source = \App\Modules\Marketplace\Services\MarketplaceReferral::isValid($this->context->requireTenantId(), $data['marketplace_ref'] ?? null) ? 'marketplace' : 'public_booking_page';
            $booking = $this->bookings->create([
                'branch_id' => $items[0]['_resource']['branch_id'],
                'customer_id' => $customer['id'],
                'title' => $title,
                'source' => $source,
                'attendee_count' => $data['attendee_count'] ?? null,
                'notes' => trim((string) ($data['notes'] ?? '')) ?: null,
                'items' => array_map(static fn ($item) => array_diff_key($item, ['_resource' => true]), $items),
            ]);
            $booking = $this->bookings->placePublic($booking['id'], $status, $hold);
            $db->transComplete();
        } catch (\Throwable $e) {
            $db->transRollback();
            throw $e;
        }

        return [
            'booking_number' => $booking['booking_number'], 'status' => $booking['status'], 'policy' => $policy,
            // Record-scoped link: shows this booking only, never the customer's other records.
            'portal_url' => \App\Modules\Portal\Services\PortalAccessService::make()->linkFor($booking['customer_id'], 'booking:' . $booking['id']),
            'currency' => $booking['currency'], 'subtotal' => (float) $booking['subtotal'], 'total' => (float) $booking['total'],
            'deposit_required' => (float) $booking['deposit_required'], 'hold_expires_at' => $booking['hold_expires_at'],
        ];
    }

    /**
     * Quote for a package: spaces (halls, grounds, equipment …), an optional
     * stay and optional catering, each priced by the server.
     *
     * @return array{currency: string, lines: list<array>, total: float, deposit: float}
     */
    public function quotePackage(array $data): array
    {
        $this->options();
        $plan = $this->packagePlan($data);
        $lines = [];
        $total = 0;
        $deposit = 0;
        foreach ($plan['items'] as $item) {
            $availability = $this->availability->check($item['_resource'], $item['start'], $item['end'], $item['quantity']);
            if (! $availability->isAvailable()) {
                throw new \App\Core\Exceptions\ConflictException(
                    $item['_resource']['name'] . ': ' . ($availability->toArray()['reasons'][0]['message'] ?? 'not available for the selected time.'),
                    ['resource_id' => $item['resource_id']], 'BOOKING_UNAVAILABLE',
                );
            }
            $quote = $this->pricing->quote($item['_resource'], $item['start'], $item['end'], $item['quantity']);
            $lines[] = ['type' => 'space', 'resource_id' => $item['resource_id'], 'description' => $item['_resource']['name'], 'detail' => $item['start'] . ' → ' . $item['end'], 'quantity' => $item['quantity'], 'total' => (float) $quote['total']];
            $total += \App\Core\Support\Money::cents($quote['total']);
            $deposit += \App\Core\Support\Money::cents($quote['deposit'] ?? 0);
        }
        if ($plan['stay'] !== null) {
            $pricing = new \App\Modules\Accommodation\Services\AccommodationPricingService();
            foreach ($plan['stay']['rooms'] as $i => $room) {
                $type = (new \App\Modules\Accommodation\Models\RoomTypeModel())->find((string) ($room['room_type_id'] ?? ''))
                    ?? throw new ValidationException('Unknown room type.', ["stay.rooms.{$i}.room_type_id" => 'Unknown room type.']);
                $inventory = $this->publicResource((string) $type['inventory_resource_id']);
                $quantity = max(1, (int) ($room['quantity'] ?? 1));
                if (! $this->availability->check($inventory, $plan['stay']['check_in'], $plan['stay']['check_out'], $quantity)->isAvailable()) {
                    throw new \App\Core\Exceptions\ConflictException($type['name'] . ' is not available for those dates.', ['room_type_id' => $type['id']], 'BOOKING_UNAVAILABLE');
                }
                $quote = $pricing->quote($type['id'], (string) ($room['rate_plan_id'] ?? ''), $plan['stay']['check_in'], $plan['stay']['check_out'], $quantity,
                    max(0, (int) ($room['adults'] ?? 0)), max(0, (int) ($room['children'] ?? 0)), $i === 0 ? ($plan['stay']['extras'] ?? []) : []);
                $lines[] = ['type' => 'stay', 'room_type_id' => $type['id'], 'description' => $quantity . ' × ' . $type['name'] . ' · ' . $quote['rate_plan'], 'detail' => $quote['nights'] . ' night' . ($quote['nights'] === 1 ? '' : 's'), 'quantity' => $quantity, 'total' => (float) $quote['total']];
                $total += \App\Core\Support\Money::cents($quote['total']);
            }
        }
        foreach ($plan['catering'] as $meal) {
            $lines[] = ['type' => 'catering', 'meal_package_id' => $meal['package']['id'], 'description' => $meal['package']['name'], 'detail' => $meal['service_date'] . ($meal['service_time'] ? ' ' . substr($meal['service_time'], 0, 5) : ''), 'quantity' => $meal['quantity'], 'total' => $meal['total']];
            $total += \App\Core\Support\Money::cents($meal['total']);
        }

        return [
            'currency' => $this->context->tenant()['currency'] ?? 'LSL',
            'lines' => $lines,
            'total' => \App\Core\Support\Money::amount($total),
            'deposit' => \App\Core\Support\Money::amount($deposit),
        ];
    }

    /**
     * One booking for the whole package: the spaces are booking items, the
     * stay attaches to the same booking, and catering becomes an order on it.
     * Everything is placed together under the availability lock, so either
     * the whole package is reserved or nothing is.
     */
    public function requestPackage(array $data): array
    {
        $options = $this->options();
        if (! $options['guest_checkout']) {
            throw new ForbiddenException('Guest checkout is not available for this organisation.', [], 'GUEST_CHECKOUT_DISABLED');
        }
        $plan = $this->packagePlan($data);
        [$name, $email, $phone] = $this->contact($data);
        $organisation = CustomerService::publicProfile((array) $data['customer']);
        // Like the public stay flow, rooms follow the organisation's policy; only
        // spaces flagged "requires approval" downgrade instant confirmation.
        [$policy, $status, $hold] = $this->disposition(array_column($plan['items'], '_resource'));
        $source = \App\Modules\Marketplace\Services\MarketplaceReferral::isValid($this->context->requireTenantId(), $data['marketplace_ref'] ?? null) ? 'marketplace' : 'public_booking_page';
        $title = trim((string) ($data['title'] ?? '')) ?: 'Online package booking for ' . ($organisation['organisation_name'] ?? $name);
        $notes = trim((string) ($data['notes'] ?? '')) ?: null;
        $guests = isset($data['attendee_count']) ? (int) $data['attendee_count'] : null;

        $result = \App\Core\Support\Transaction::run(function () use ($plan, $name, $email, $phone, $organisation, $status, $hold, $source, $title, $notes, $guests): array {
            $customer = (new CustomerService($this->context, service('audit')))->resolvePublic($name, $email, $phone, 'public_booking_page', $organisation);
            $booking = null;
            if ($plan['items'] !== []) {
                $booking = $this->bookings->create([
                    'branch_id' => $plan['items'][0]['_resource']['branch_id'], 'customer_id' => $customer['id'], 'title' => $title,
                    'source' => $source, 'attendee_count' => $guests, 'notes' => $notes,
                    'items' => array_map(static fn ($item) => array_diff_key($item, ['_resource' => true]), $plan['items']),
                ]);
            }
            if ($plan['stay'] !== null) {
                $stays = new \App\Modules\Accommodation\Services\StayService($this->context, $this->bookings, new \App\Modules\Accommodation\Services\AccommodationPricingService(), service('audit'));
                $stay = $stays->create([
                    ...$plan['stay'], 'customer_id' => $customer['id'], 'title' => $title, 'source' => $source,
                    'special_requests' => $notes, ...($booking !== null ? ['booking_id' => $booking['id']] : ['_draft' => true]),
                ]);
                $booking ??= $this->bookings->find($stay['booking_id']);
            }
            $cateringTotal = 0.0;
            if ($plan['catering'] !== []) {
                $order = \App\Modules\Catering\Services\CateringOrderService::make()->create([
                    'booking_id' => $booking['id'], 'customer_id' => $customer['id'], 'title' => 'Catering · ' . $title, 'source' => 'public_package',
                    'guest_count' => $guests, 'notes' => $notes,
                    'items' => array_map(static fn ($m) => ['meal_package_id' => $m['package']['id'], 'quantity' => $m['quantity'], 'days' => $m['days'], 'service_date' => $m['service_date'], 'service_time' => $m['service_time']], $plan['catering']),
                ]);
                $cateringTotal = (float) $order['total'];
            }
            $booking = $this->bookings->placePublic($booking['id'], $status, $hold);

            return [$booking, $cateringTotal];
        });
        [$booking, $cateringTotal] = $result;
        $total = \App\Core\Support\Money::amount(\App\Core\Support\Money::cents($booking['total']) + \App\Core\Support\Money::cents($cateringTotal));

        return [
            'booking_number' => $booking['booking_number'], 'status' => $booking['status'], 'policy' => $policy,
            'portal_url' => \App\Modules\Portal\Services\PortalAccessService::make()->linkFor($booking['customer_id'], 'booking:' . $booking['id']),
            'currency' => $booking['currency'], 'subtotal' => $total, 'total' => $total, 'catering_total' => $cateringTotal,
            'deposit_required' => (float) $booking['deposit_required'], 'hold_expires_at' => $booking['hold_expires_at'],
        ];
    }

    /** Validates and normalises a package request (spaces, stay, catering). */
    private function packagePlan(array $data): array
    {
        $rawItems = $data['items'] ?? [];
        $items = $rawItems === [] || $rawItems === null ? [] : $this->items($rawItems);
        foreach ($items as $i => $item) {
            if ($item['_resource']['booking_mode'] === 'nightly' && service('moduleService')->isEnabled('accommodation')
                && (new \App\Modules\Accommodation\Models\RoomTypeModel())->where('inventory_resource_id', $item['resource_id'])->countAllResults() > 0) {
                throw new ValidationException('Book rooms in the stay section of your package.', ["items.{$i}.resource_id" => 'Rooms are booked as a stay.']);
            }
        }

        $stay = null;
        if (! empty($data['stay'])) {
            if (! service('moduleService')->isEnabled('accommodation')) {
                throw new ValidationException('Stays cannot be booked here.', ['stay' => 'Accommodation is not available.']);
            }
            $config = service('moduleService')->configuration($this->context->requireTenantId(), 'accommodation');
            if (! ($config['public_booking_enabled'] ?? true)) {
                throw new ForbiddenException('Public accommodation booking is not enabled.', [], 'PUBLIC_BOOKING_DISABLED');
            }
            $raw = (array) $data['stay'];
            foreach (['branch_id', 'check_in', 'check_out', 'adults', 'rooms'] as $field) {
                if (empty($raw[$field])) {
                    throw new ValidationException('Complete the stay details.', ["stay.{$field}" => 'Required.']);
                }
            }
            if (! is_array($raw['rooms']) || count($raw['rooms']) > 10) {
                throw new ValidationException('Choose between 1 and 10 room types.', ['stay.rooms' => 'Invalid rooms.']);
            }
            $stay = [
                'branch_id' => (string) $raw['branch_id'], 'check_in' => substr((string) $raw['check_in'], 0, 10), 'check_out' => substr((string) $raw['check_out'], 0, 10),
                'adults' => max(1, (int) $raw['adults']), 'children' => max(0, (int) ($raw['children'] ?? 0)),
                'rooms' => array_values(array_map(static fn ($r) => array_intersect_key((array) $r, array_flip(['room_type_id', 'rate_plan_id', 'quantity', 'adults', 'children'])), $raw['rooms'])),
                'extras' => array_values(array_map(static fn ($x) => array_intersect_key((array) $x, array_flip(['extra_id', 'quantity', 'persons'])), (array) ($raw['extras'] ?? []))),
            ];
        }

        $catering = [];
        if (! empty($data['catering'])) {
            if (! service('moduleService')->isEnabled('catering')) {
                throw new ValidationException('Catering cannot be added here.', ['catering' => 'Catering is not available.']);
            }
            if (! is_array($data['catering']) || count($data['catering']) > 30) {
                throw new ValidationException('Add at most 30 meals.', ['catering' => 'Too many meals.']);
            }
            foreach (array_values($data['catering']) as $i => $meal) {
                $package = (new \App\Modules\Catering\Models\MealPackageModel())->where('active', 1)->where('pricing_type !=', 'custom')->find((string) ($meal['meal_package_id'] ?? ''))
                    ?? throw new ValidationException('Unknown meal package.', ["catering.{$i}.meal_package_id" => 'Unknown package.']);
                $quantity = (int) ($meal['quantity'] ?? 0);
                $days = max(1, min(60, (int) ($meal['days'] ?? 1)));
                if ($quantity < max(1, (int) $package['minimum_quantity']) || $quantity > 10000) {
                    throw new ValidationException("{$package['name']} needs at least {$package['minimum_quantity']}.", ["catering.{$i}.quantity" => 'Below the package minimum.']);
                }
                $date = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) ($meal['service_date'] ?? ''));
                if ($date === false || $date->format('Y-m-d') < date('Y-m-d')) {
                    throw new ValidationException('Choose a future date for each meal.', ["catering.{$i}.service_date" => 'Invalid date.']);
                }
                $time = isset($meal['service_time']) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', substr((string) $meal['service_time'], 0, 5)) ? substr((string) $meal['service_time'], 0, 5) : null;
                $catering[] = [
                    'package' => $package, 'quantity' => $quantity, 'days' => $days, 'service_date' => $date->format('Y-m-d'), 'service_time' => $time,
                    'total' => \App\Core\Support\Money::amount(\App\Modules\Catering\Services\CateringPricing::totalCents($package['pricing_type'], (float) $package['price'], $quantity, $days)),
                ];
            }
        }

        if ($items === [] && $stay === null) {
            throw new ValidationException('Add at least one space or a stay to your package.', ['items' => 'Nothing to book.']);
        }

        return ['items' => $items, 'stay' => $stay, 'catering' => $catering];
    }

    /** Validated contact details from a public form (shared with package requests). @return array{string, string, string} */
    public function contactDetails(array $data): array
    {
        return $this->contact($data);
    }

    /** Public booking policy for these resources (shared with package requests). @return array{string, string, ?string} */
    public function dispositionFor(array $resources): array
    {
        return $this->disposition($resources);
    }

    /** @return array{string, string, string} name, email, phone */
    private function contact(array $data): array
    {
        $name = trim((string) ($data['customer']['name'] ?? ''));
        $email = strtolower(trim((string) ($data['customer']['email'] ?? '')));
        $phone = trim((string) ($data['customer']['phone'] ?? ''));
        if (mb_strlen($name) < 2 || mb_strlen($name) > 150 || mb_strlen($email) > 191
            || ! filter_var($email, FILTER_VALIDATE_EMAIL) || $phone === '' || mb_strlen($phone) > 50) {
            throw new ValidationException('Please provide valid contact details.', [
                'customer.name' => 'Name is required.', 'customer.email' => 'A valid email is required.', 'customer.phone' => 'Phone is required.',
            ]);
        }

        return [$name, $email, $phone];
    }

    /**
     * Public policy → initial booking status and hold. Any resource that
     * requires approval turns instant confirmation into manual approval.
     *
     * @return array{string, string, ?string} policy, status, hold expiry
     */
    private function disposition(array $resources): array
    {
        $configuration = service('moduleService')->configuration($this->context->requireTenantId(), 'bookings');
        $policy = $this->policy($configuration['public_policy'] ?? null);
        if ($policy === 'instant_confirmation' && array_filter($resources, static fn ($resource) => (bool) $resource['requires_approval']) !== []) {
            $policy = 'manual_approval';
        }
        $status = match ($policy) {
            'instant_confirmation' => 'confirmed',
            'quotation_required' => 'quotation_sent',
            'deposit_required', 'full_payment_required' => 'awaiting_payment',
            default => 'pending',
        };

        return [$policy, $status, $status === 'confirmed' ? null : $this->hold((int) ($configuration['default_hold_minutes'] ?? 60))];
    }

    private function items(mixed $input): array
    {
        if (! is_array($input) || $input === [] || count($input) > 10) {
            throw new ValidationException('Select between 1 and 10 resources.', ['items' => 'Invalid selection.']);
        }
        $items = [];
        foreach (array_values($input) as $index => $item) {
            if (! is_array($item) || empty($item['resource_id']) || empty($item['start']) || empty($item['end'])) {
                throw new ValidationException('Each selection needs a resource, start and end.', ["items.{$index}" => 'Incomplete selection.']);
            }
            $quantity = filter_var($item['quantity'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($quantity === false) {
                throw new ValidationException('Quantity must be a positive whole number.', ["items.{$index}.quantity" => 'Invalid quantity.']);
            }
            $items[] = [
                'resource_id' => (string) $item['resource_id'], 'start' => (string) $item['start'], 'end' => (string) $item['end'],
                'quantity' => $quantity, '_resource' => $this->publicResource((string) $item['resource_id']),
            ];
        }

        return $items;
    }

    private function publicResource(string $id): array
    {
        $this->assertEnabled();
        $resource = (new ResourceModel())->find($id);
        if ($resource === null || $resource['status'] !== 'active' || ! (bool) $resource['publicly_bookable']) {
            throw new NotFoundException('Resource not found.');
        }

        return $resource;
    }

    private function assertEnabled(): void
    {
        if (! service('featureService')->isEnabled('public_booking')) {
            throw new NotFoundException('Public booking is not available.');
        }
    }

    private function policy(mixed $value): string
    {
        return in_array($value, self::POLICIES, true) ? $value : 'manual_approval';
    }

    private function hold(int $minutes): string
    {
        $minutes = min(1440, max(5, $minutes));
        $timezone = new \DateTimeZone($this->context->tenant()['timezone'] ?? 'Africa/Maseru');

        return (new \DateTimeImmutable('now', $timezone))->modify("+{$minutes} minutes")->format('Y-m-d H:i:s');
    }
}
