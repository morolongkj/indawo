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
        $name = trim((string) ($data['customer']['name'] ?? ''));
        $email = strtolower(trim((string) ($data['customer']['email'] ?? '')));
        $phone = trim((string) ($data['customer']['phone'] ?? ''));
        if (mb_strlen($name) < 2 || mb_strlen($name) > 150 || mb_strlen($email) > 191
            || ! filter_var($email, FILTER_VALIDATE_EMAIL) || $phone === '' || mb_strlen($phone) > 50) {
            throw new ValidationException('Please provide valid contact details.', [
                'customer.name' => 'Name is required.', 'customer.email' => 'A valid email is required.', 'customer.phone' => 'Phone is required.',
            ]);
        }

        $configuration = service('moduleService')->configuration($this->context->requireTenantId(), 'bookings');
        $policy = $this->policy($configuration['public_policy'] ?? null);
        if ($policy === 'instant_confirmation' && array_filter($items, static fn ($item) => (bool) $item['_resource']['requires_approval']) !== []) {
            $policy = 'manual_approval';
        }
        $status = match ($policy) {
            'instant_confirmation' => 'confirmed',
            'quotation_required' => 'quotation_sent',
            'deposit_required', 'full_payment_required' => 'awaiting_payment',
            default => 'pending',
        };
        $hold = $status === 'confirmed' ? null : $this->hold((int) ($configuration['default_hold_minutes'] ?? 60));

        $db = db_connect();
        $db->transException(true)->transStart();
        try {
            $customer = (new CustomerService($this->context, service('audit')))->resolvePublic($name, $email, $phone, 'public_booking_page');
            $title = trim((string) ($data['title'] ?? '')) ?: 'Online booking for ' . $name;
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
