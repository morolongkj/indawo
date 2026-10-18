<?php

namespace App\Modules\Bookings\Services;

use App\Core\Audit\AuditService;
use App\Core\Exceptions\ConflictException;
use App\Core\Exceptions\ForbiddenException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Exceptions\ValidationException;
use App\Core\Support\Paginator;
use App\Core\Support\Uuid;
use App\Core\Tenancy\TenantContext;
use App\Modules\Bookings\Models\BookingItemModel;
use App\Modules\Bookings\Models\BookingModel;
use App\Modules\Bookings\Models\BookingStatusHistoryModel;
use App\Modules\Branches\Models\BranchModel;
use App\Modules\Customers\Models\CustomerModel;
use App\Modules\Customers\Services\CustomerService;
use App\Modules\Resources\Models\ResourceModel;
use App\Modules\Resources\Services\AvailabilityService;
use App\Modules\Resources\Services\PricingService;
use CodeIgniter\Events\Events;
use DateTimeImmutable;
use DateTimeZone;

final class BookingService
{
    private const MAX_ITEMS = 50;

    public function __construct(
        private readonly TenantContext $context,
        private readonly AvailabilityService $availability,
        private readonly PricingService $pricing,
        private readonly AuditService $audit,
    ) {
    }

    public function paginate(array $params, array $filters = []): array
    {
        $model = new BookingModel();
        foreach (['branch_id', 'customer_id', 'status', 'source', 'series_id'] as $field) {
            if (! empty($filters[$field])) {
                $model->where($field, $filters[$field]);
            }
        }
        if (! empty($filters['from'])) {
            $model->where('ends_at >=', $filters['from'] . ' 00:00:00');
        }
        if (! empty($filters['to'])) {
            $model->where('starts_at <=', $filters['to'] . ' 23:59:59');
        }

        $page = Paginator::paginate(
            $model,
            $params,
            ['booking_number', 'title'],
            ['booking_number', 'title', 'status', 'starts_at', 'total', 'created_at'],
            'created_at',
        );
        $page['items'] = $this->presentMany($page['items'], false);

        return $page;
    }

    public function find(string $id): array
    {
        return $this->presentMany([$this->load($id)], true)[0];
    }

    public function create(array $data): array
    {
        $customer = $this->customer($data['customer_id']);
        $branchId = $this->branch($data['branch_id'] ?? null);
        $items = $this->prepareItems($data['items'] ?? []);
        $this->assertItemsUseAccessibleBranches($items);
        $id = Uuid::v7();
        $summary = $this->summarise($items);
        $row = [
            'id' => $id,
            'branch_id' => $branchId,
            'customer_id' => $customer['id'],
            'booking_number' => 'BKG-' . strtoupper(substr(str_replace('-', '', $id), -8)),
            'title' => trim($data['title']),
            'status' => 'draft',
            'source' => $data['source'] ?? 'internal',
            'attendee_count' => isset($data['attendee_count']) ? (int) $data['attendee_count'] : null,
            'notes' => $data['notes'] ?? null,
            'internal_notes' => $data['internal_notes'] ?? null,
            'created_by' => $this->context->userId(),
            ...$summary,
        ];

        $this->transaction(function () use ($row, $items): void {
            (new BookingModel())->insert($row);
            $this->replaceItems($row['id'], $items);
            $this->history($row['id'], null, 'draft');
        });
        $this->audit->log('booking.created', 'booking', $id, null, $this->auditValues($row));

        return $this->find($id);
    }

    public function update(string $id, array $data): array
    {
        $booking = $this->load($id);
        if (! in_array($booking['status'], ['draft', 'pending'], true)) {
            throw new ConflictException('Only draft or pending bookings can be edited.', [], 'BOOKING_NOT_EDITABLE');
        }

        $itemsChanged = array_key_exists('items', $data);
        $items = $itemsChanged
            ? $this->prepareItems($data['items'])
            : (new BookingItemModel())->where('booking_id', $id)->findAll();
        $this->assertItemsUseAccessibleBranches($items);
        $update = array_intersect_key($data, array_flip(['title', 'source', 'attendee_count', 'notes', 'internal_notes']));
        if (isset($update['title'])) {
            $update['title'] = trim($update['title']);
        }
        if (isset($data['customer_id'])) {
            $update['customer_id'] = $this->customer($data['customer_id'])['id'];
        }
        if (isset($data['branch_id'])) {
            $update['branch_id'] = $this->branch($data['branch_id']);
        }
        if ($itemsChanged) {
            $update = [...$update, ...$this->summarise($items)];
        }

        $save = function () use ($id, $booking, $update, $items, $data): void {
            if ($booking['status'] === 'pending') {
                $this->assertAvailable($items, $id);
            }
            (new BookingModel())->update($id, $update);
            if (array_key_exists('items', $data)) {
                $this->replaceItems($id, $items);
            }
        };

        if ($booking['status'] === 'pending') {
            $oldResourceIds = array_column((new BookingItemModel())->where('booking_id', $id)->findAll(), 'resource_id');
            $this->availability->withLock([...$oldResourceIds, ...array_column($items, 'resource_id')], $save);
        } else {
            $this->transaction($save);
        }
        $after = $this->load($id);
        $this->audit->log('booking.updated', 'booking', $id, $this->auditValues($booking), $this->auditValues($after));

        return $this->find($id);
    }

    public function submit(string $id, ?string $holdExpiresAt = null): array
    {
        $booking = $this->load($id);
        if ($booking['status'] !== 'draft') {
            throw new ConflictException('Only draft bookings can be submitted.', [], 'INVALID_BOOKING_TRANSITION');
        }
        $items = (new BookingItemModel())->where('booking_id', $id)->findAll();
        if ($items === []) {
            throw new ValidationException('Add at least one booking item before submitting.', ['items' => 'At least one item is required.']);
        }
        $hold = $this->holdExpiry($holdExpiresAt);

        $this->availability->withLock(array_column($items, 'resource_id'), function () use ($id, $items, $hold): void {
            $this->assertAvailable($items, $id);
            (new BookingModel())->update($id, ['status' => 'pending', 'hold_expires_at' => $hold]);
            $this->history($id, 'draft', 'pending', $hold ? 'Tentative hold' : null);
        });
        $this->audit->log('booking.submitted', 'booking', $id, ['status' => 'draft'], ['status' => 'pending', 'hold_expires_at' => $hold]);

        return $this->find($id);
    }

    /** Place a public draft directly into the policy-selected occupying state. */
    public function placePublic(string $id, string $status, ?string $holdExpiresAt = null): array
    {
        if ($this->context->actorType() !== TenantContext::ACTOR_PUBLIC) {
            throw new ForbiddenException('Public placement is only available to public booking requests.');
        }
        if (! in_array($status, ['pending', 'quotation_sent', 'awaiting_payment', 'confirmed'], true)) {
            throw new ValidationException('Invalid public booking disposition.', ['status' => 'Invalid disposition.']);
        }
        $booking = $this->load($id);
        if ($booking['status'] !== 'draft' || ! in_array($booking['source'], ['public_booking_page', 'marketplace'], true)) {
            throw new ConflictException('This public booking cannot be placed.', [], 'INVALID_BOOKING_TRANSITION');
        }
        $items = (new BookingItemModel())->where('booking_id', $id)->findAll();
        $hold = $status === 'confirmed' ? null : $this->holdExpiry($holdExpiresAt);

        $this->availability->withLock(array_column($items, 'resource_id'), function () use ($id, $items, $status, $hold): void {
            $this->assertAvailable($items, $id);
            (new BookingModel())->update($id, ['status' => $status, 'hold_expires_at' => $hold]);
            $this->history($id, 'draft', $status, 'Public booking request');
        });
        $this->audit->log('booking.public_requested', 'booking', $id, ['status' => 'draft'], ['status' => $status, 'hold_expires_at' => $hold]);

        return $this->find($id);
    }

    public function confirm(string $id): array
    {
        $booking = $this->load($id);
        if (! in_array($booking['status'], ['pending', 'quotation_sent', 'awaiting_payment'], true)) {
            throw new ConflictException('This booking cannot be confirmed from its current status.', [], 'INVALID_BOOKING_TRANSITION');
        }
        $items = (new BookingItemModel())->where('booking_id', $id)->findAll();
        $this->availability->withLock(array_column($items, 'resource_id'), function () use ($id, $items, $booking): void {
            $this->assertAvailable($items, $id);
            (new BookingModel())->update($id, ['status' => 'confirmed', 'hold_expires_at' => null]);
            $this->history($id, $booking['status'], 'confirmed');
        });
        $this->audit->log('booking.confirmed', 'booking', $id, ['status' => $booking['status']], ['status' => 'confirmed']);

        return $this->find($id);
    }

    public function cancel(string $id, string $reason): array
    {
        $booking = $this->load($id);
        if (in_array($booking['status'], ['completed', 'cancelled', 'no_show'], true)) {
            throw new ConflictException('This booking can no longer be cancelled.', [], 'INVALID_BOOKING_TRANSITION');
        }
        $this->transaction(function () use ($id, $booking, $reason): void {
            (new BookingModel())->update($id, [
                'status' => 'cancelled', 'hold_expires_at' => null, 'cancelled_at' => date('Y-m-d H:i:s'),
                'cancelled_by' => $this->context->userId(), 'cancellation_reason' => trim($reason),
            ]);
            $this->history($id, $booking['status'], 'cancelled', $reason);
        });
        $this->audit->log('booking.cancelled', 'booking', $id, ['status' => $booking['status']], ['status' => 'cancelled', 'reason' => $reason]);

        return $this->find($id);
    }

    /**
     * Adds items to an existing (not yet finished) booking — e.g. the room
     * inventory of a stay attached to a conference booking, so one customer
     * keeps one primary booking. Availability is rechecked under lock for
     * occupying bookings. Returns the new item ids in input order.
     *
     * @return list<string>
     */
    public function appendItems(string $id, array $rawItems): array
    {
        $booking = $this->load($id);
        if (! in_array($booking['status'], ['draft', 'pending', 'quotation_sent', 'awaiting_payment', 'confirmed'], true)) {
            throw new ConflictException('Items can only be added to an open booking.', [], 'BOOKING_NOT_EDITABLE');
        }
        $items = $this->prepareItems($rawItems);
        $this->assertItemsUseAccessibleBranches($items);
        $ids = [];
        $this->availability->withLock(array_column($items, 'resource_id'), function () use ($id, $booking, $items, &$ids): void {
            if ($booking['status'] !== 'draft') {
                $this->assertAvailable($items, $id);
            }
            $deposit = 0.0;
            foreach ($items as $item) {
                $deposit += (float) ($item['_deposit'] ?? 0);
                unset($item['_currency'], $item['_deposit']);
                $ids[] = (new BookingItemModel())->create(['booking_id' => $id, ...$item]);
            }
            $this->refreshTotals($id, $deposit);
        });
        $this->audit->log('booking.items_added', 'booking', $id, null, ['items' => count($ids)]);

        return $ids;
    }

    /** Recomputes booking totals and window from its items (plus an optional extra amount, e.g. stay extras). */
    public function refreshTotals(string $id, float $addDeposit = 0.0, float $extraAmount = 0.0): void
    {
        $booking = $this->load($id);
        $rows = (new BookingItemModel())->where('booking_id', $id)->findAll();
        (new BookingModel())->update($id, [
            'subtotal' => round(array_sum(array_map(static fn ($r) => (float) $r['subtotal'], $rows)) + $extraAmount, 2),
            'total' => round(array_sum(array_map(static fn ($r) => (float) $r['total'], $rows)) + $extraAmount, 2),
            'starts_at' => min(array_column($rows, 'start_datetime')),
            'ends_at' => max(array_column($rows, 'end_datetime')),
            'deposit_required' => round((float) $booking['deposit_required'] + $addDeposit, 2),
        ]);
    }

    /**
     * Commercial (pre-confirmation) status changes driven by quotations and
     * payment policies. Occupancy is unaffected: all of these states hold
     * inventory, so no availability recheck is needed.
     */
    public function commercialTransition(string $id, string $toStatus, ?string $reason = null): array
    {
        $booking = $this->load($id);
        $allowed = [
            'draft' => ['quotation_sent'],
            'pending' => ['quotation_sent', 'awaiting_payment'],
            'quotation_sent' => ['awaiting_payment', 'pending'],
            'awaiting_payment' => ['pending'],
        ];
        if ($booking['status'] === $toStatus) {
            return $this->find($id);
        }
        if (! in_array($toStatus, $allowed[$booking['status']] ?? [], true)) {
            throw new ConflictException('Invalid booking status transition.', [], 'INVALID_BOOKING_TRANSITION');
        }
        if ($booking['status'] === 'draft') {
            $items = (new BookingItemModel())->where('booking_id', $id)->findAll();
            $this->availability->withLock(array_column($items, 'resource_id'), function () use ($id, $items, $toStatus, $reason): void {
                $this->assertAvailable($items, $id);
                (new BookingModel())->update($id, ['status' => $toStatus]);
                $this->history($id, 'draft', $toStatus, $reason);
            });
        } else {
            $this->transaction(function () use ($id, $booking, $toStatus, $reason): void {
                (new BookingModel())->update($id, ['status' => $toStatus]);
                $this->history($id, $booking['status'], $toStatus, $reason);
            });
        }
        $this->audit->log('booking.status_changed', 'booking', $id, ['status' => $booking['status']], ['status' => $toStatus, 'reason' => $reason]);

        return $this->find($id);
    }

    public function transition(string $id, string $toStatus): array
    {
        $booking = $this->load($id);
        $allowed = [
            'confirmed' => ['checked_in', 'in_progress', 'no_show'],
            'checked_in' => ['in_progress', 'completed'],
            'in_progress' => ['completed'],
        ];
        if (! in_array($toStatus, $allowed[$booking['status']] ?? [], true)) {
            throw new ConflictException('Invalid booking status transition.', [], 'INVALID_BOOKING_TRANSITION');
        }
        $this->transaction(function () use ($id, $booking, $toStatus): void {
            (new BookingModel())->update($id, ['status' => $toStatus]);
            $this->history($id, $booking['status'], $toStatus);
        });
        $this->audit->log('booking.status_changed', 'booking', $id, ['status' => $booking['status']], ['status' => $toStatus]);

        return $this->find($id);
    }

    private function prepareItems(mixed $input): array
    {
        if (! is_array($input) || $input === [] || count($input) > self::MAX_ITEMS) {
            throw new ValidationException('A booking requires between 1 and ' . self::MAX_ITEMS . ' items.', ['items' => 'Invalid number of items.']);
        }
        $items = [];
        $currency = null;
        foreach (array_values($input) as $index => $item) {
            if (! is_array($item) || empty($item['resource_id']) || empty($item['start']) || empty($item['end'])) {
                throw new ValidationException('Each booking item requires a resource, start and end.', ["items.{$index}" => 'Resource, start and end are required.']);
            }
            $resource = (new ResourceModel())->find((string) $item['resource_id'])
                ?? throw new ValidationException('Unknown or inaccessible resource.', ["items.{$index}.resource_id" => 'Unknown resource.']);
            $quantity = filter_var($item['quantity'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($quantity === false) {
                throw new ValidationException('Item quantity must be a positive integer.', ["items.{$index}.quantity" => 'Invalid quantity.']);
            }
            $quote = $this->pricing->quote($resource, (string) $item['start'], (string) $item['end'], $quantity);
            $itemCurrency = $quote['currency'] ?? ($this->context->tenant()['currency'] ?? 'LSL');
            if ($currency !== null && $currency !== $itemCurrency) {
                throw new ValidationException('All booking items must use the same currency.', ['items' => 'Mixed currencies are not supported.']);
            }
            $currency = $itemCurrency;
            $items[] = [
                'branch_id' => $resource['branch_id'],
                'resource_id' => $resource['id'],
                'description' => trim((string) ($item['description'] ?? $resource['name'])) ?: $resource['name'],
                'quantity' => $quantity,
                'booking_mode' => $resource['booking_mode'],
                'start_datetime' => $quote['window']['start'],
                'end_datetime' => $quote['window']['end'],
                'check_in_date' => $resource['booking_mode'] === 'nightly' ? substr((string) $item['start'], 0, 10) : null,
                'check_out_date' => $resource['booking_mode'] === 'nightly' ? substr((string) $item['end'], 0, 10) : null,
                'pricing_unit' => $quote['unit'],
                'unit_price' => $quote['base_price'],
                'subtotal' => $quote['subtotal'],
                'discount' => 0,
                'tax' => 0,
                'total' => $quote['total'],
                'pricing_snapshot' => $quote,
                'notes' => isset($item['notes']) ? trim((string) $item['notes']) : null,
                '_currency' => $itemCurrency,
                '_deposit' => $quote['deposit'],
            ];
        }

        return $items;
    }

    private function summarise(array $items): array
    {
        $starts = array_column($items, 'start_datetime');
        $ends = array_column($items, 'end_datetime');

        return [
            'currency' => $items[0]['_currency'] ?? ($this->context->tenant()['currency'] ?? 'LSL'),
            'starts_at' => min($starts),
            'ends_at' => max($ends),
            'subtotal' => round(array_sum(array_map(static fn ($i) => (float) $i['subtotal'], $items)), 2),
            'discount' => 0,
            'tax' => 0,
            'total' => round(array_sum(array_map(static fn ($i) => (float) $i['total'], $items)), 2),
            'deposit_required' => round(array_sum(array_map(static fn ($i) => (float) ($i['_deposit'] ?? 0), $items)), 2),
        ];
    }

    private function replaceItems(string $bookingId, array $items): void
    {
        (new BookingItemModel())->where('booking_id', $bookingId)->delete();
        foreach ($items as $item) {
            unset($item['_currency'], $item['_deposit']);
            (new BookingItemModel())->insert(['booking_id' => $bookingId, ...$item]);
        }
    }

    private function assertAvailable(array $items, string $ignoreBookingId): void
    {
        foreach ($items as $index => $item) {
            $result = $this->availability->check($item['resource_id'], $item['start_datetime'], $item['end_datetime'], (int) $item['quantity'], ['ignore_reference' => $ignoreBookingId]);
            if (! $result->isAvailable()) {
                throw new ConflictException('One or more booking items are no longer available.', [
                    'item_index' => $index, 'resource_id' => $item['resource_id'], 'availability' => $result->toArray(),
                ], 'BOOKING_UNAVAILABLE');
            }
        }
    }

    private function assertItemsUseAccessibleBranches(array $items): void
    {
        foreach (array_unique(array_column($items, 'branch_id')) as $branchId) {
            if (! $this->context->canAccessBranch($branchId)) {
                throw new ForbiddenException('A booking item belongs to a branch you cannot access.');
            }
        }
    }

    private function customer(string $id): array
    {
        $customer = (new CustomerModel())->find($id) ?? throw new ValidationException('Unknown customer.', ['customer_id' => 'Unknown customer.']);
        if ($customer['status'] === 'blocked') {
            throw new ConflictException('This customer is blocked from new bookings.', [], 'CUSTOMER_BLOCKED');
        }

        return $customer;
    }

    private function branch(?string $id): string
    {
        if ($id === null || $id === '') {
            $branch = (new BranchModel())->where('is_main', 1)->first();
            if ($branch === null) {
                throw new ValidationException('Select a branch.', ['branch_id' => 'Branch is required.']);
            }
            return $branch['id'];
        }
        if (! $this->context->canAccessBranch($id) || (new BranchModel())->find($id) === null) {
            throw new ValidationException('Unknown or inaccessible branch.', ['branch_id' => 'Unknown branch.']);
        }
        return $id;
    }

    private function holdExpiry(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }
        $timezone = new DateTimeZone($this->context->tenant()['timezone'] ?? 'Africa/Maseru');
        try {
            $expiry = new DateTimeImmutable(trim($value), $timezone);
        } catch (\Throwable) {
            throw new ValidationException('Hold expiry must be within the next 30 days.', ['hold_expires_at' => 'Invalid hold expiry.']);
        }
        $now = new DateTimeImmutable('now', $timezone);
        if ($expiry <= $now || $expiry > $now->modify('+30 days')) {
            throw new ValidationException('Hold expiry must be within the next 30 days.', ['hold_expires_at' => 'Invalid hold expiry.']);
        }

        return $expiry->format('Y-m-d H:i:s');
    }

    private function load(string $id): array
    {
        return (new BookingModel())->find($id) ?? throw new NotFoundException('Booking not found.');
    }

    private function history(string $bookingId, ?string $from, string $to, ?string $reason = null): void
    {
        (new BookingStatusHistoryModel())->insert([
            'booking_id' => $bookingId, 'from_status' => $from, 'to_status' => $to, 'reason' => $reason,
            'changed_by' => $this->context->userId(), 'created_at' => date('Y-m-d H:i:s'),
        ]);
        // Single choke point for every status change: other modules (finance,
        // notifications, operations) react to this event.
        Events::trigger('booking.statusChanged', ['booking_id' => $bookingId, 'from' => $from, 'to' => $to, 'reason' => $reason]);
    }

    private function presentMany(array $bookings, bool $withHistory): array
    {
        if ($bookings === []) {
            return [];
        }
        $ids = array_column($bookings, 'id');
        $customerIds = array_values(array_unique(array_column($bookings, 'customer_id')));
        $customers = array_column((new CustomerModel())->whereIn('id', $customerIds)->findAll(), null, 'id');
        $items = (new BookingItemModel())->whereIn('booking_id', $ids)->orderBy('start_datetime')->findAll();
        $history = $withHistory ? (new BookingStatusHistoryModel())->whereIn('booking_id', $ids)->orderBy('created_at')->findAll() : [];

        return array_map(static function (array $booking) use ($customers, $items, $history, $withHistory): array {
            unset($booking['deleted_at'], $booking['created_by'], $booking['cancelled_by']);
            $booking['customer'] = isset($customers[$booking['customer_id']]) ? CustomerService::present($customers[$booking['customer_id']]) : null;
            $booking['items'] = array_values(array_filter($items, static fn ($item) => $item['booking_id'] === $booking['id']));
            $booking['item_count'] = count($booking['items']);
            if (! $withHistory) {
                unset($booking['items']);
            } else {
                $booking['status_history'] = array_values(array_filter($history, static fn ($row) => $row['booking_id'] === $booking['id']));
            }
            return $booking;
        }, $bookings);
    }

    private function auditValues(array $booking): array
    {
        return array_intersect_key($booking, array_flip(['booking_number', 'title', 'status', 'customer_id', 'branch_id', 'starts_at', 'ends_at', 'total']));
    }

    private function transaction(callable $callback): mixed
    {
        return \App\Core\Support\Transaction::run($callback);
    }
}
