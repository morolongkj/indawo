<?php

namespace App\Modules\Catering\Services;

use App\Core\Audit\AuditService;
use App\Core\Exceptions\ConflictException;
use App\Core\Exceptions\ForbiddenException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Exceptions\ValidationException;
use App\Core\Support\DocumentNumberService;
use App\Core\Support\Money;
use App\Core\Support\Paginator;
use App\Core\Support\Transaction;
use App\Core\Support\Uuid;
use App\Core\Tenancy\TenantContext;
use App\Modules\Bookings\Models\BookingModel;
use App\Modules\Branches\Models\BranchModel;
use App\Modules\Catering\Models\CateringOrderItemModel;
use App\Modules\Catering\Models\CateringOrderModel;
use App\Modules\Catering\Models\DietaryRequirementModel;
use App\Modules\Catering\Models\MealPackageModel;
use App\Modules\Catering\Models\MenuModel;
use App\Modules\Customers\Models\CustomerModel;
use App\Modules\Customers\Services\CustomerService;
use App\Modules\Events\Models\EventModel;
use App\Modules\Finance\Services\FinanceIntegration;

/**
 * Catering orders: draft → confirmed → in_preparation → completed, or
 * cancelled. Prices come from meal packages (server side); only "custom"
 * lines take a staff-quoted price. Draft orders are editable; committed
 * orders appear on the kitchen schedule and in the booking's invoice.
 */
final class CateringOrderService
{
    private const TRANSITIONS = [
        'draft' => ['confirmed', 'cancelled'],
        'confirmed' => ['in_preparation', 'cancelled', 'draft'],
        'in_preparation' => ['completed'],
    ];

    public function __construct(
        private readonly TenantContext $context,
        private readonly AuditService $audit,
        private readonly DocumentNumberService $numbers,
    ) {
    }

    public static function make(): self
    {
        $context = service('tenantContext');

        return new self($context, service('audit'), new DocumentNumberService($context));
    }

    public function paginate(array $params, array $filters = []): array
    {
        $model = new CateringOrderModel();
        foreach (['branch_id', 'booking_id', 'event_id', 'customer_id', 'status'] as $field) {
            if (! empty($filters[$field])) {
                $model->where($field, $filters[$field]);
            }
        }
        $page = Paginator::paginate($model, $params, ['order_number', 'title'], ['order_number', 'title', 'status', 'total', 'created_at']);
        $page['items'] = $this->presentMany($page['items'], false);

        return $page;
    }

    public function find(string $id): array
    {
        return $this->presentMany([$this->load($id)], true)[0];
    }

    public function create(array $data): array
    {
        $booking = ! empty($data['booking_id']) ? ((new BookingModel())->find($data['booking_id']) ?? throw new ValidationException('Unknown booking.', ['booking_id' => 'Unknown booking.'])) : null;
        $event = ! empty($data['event_id']) && service('moduleService')->isEnabled('events')
            ? ((new EventModel())->find($data['event_id']) ?? throw new ValidationException('Unknown event.', ['event_id' => 'Unknown event.'])) : null;
        $customerId = $data['customer_id'] ?? $booking['customer_id'] ?? $event['customer_id'] ?? null;
        $customer = $customerId ? (new CustomerModel())->find($customerId) : null;
        if ($customer === null) {
            throw new ValidationException('Select a customer or a booking.', ['customer_id' => 'Customer is required.']);
        }
        if ($booking !== null && $booking['customer_id'] !== $customer['id']) {
            throw new ValidationException('The booking belongs to a different customer.', ['customer_id' => 'Customer mismatch.']);
        }
        $branchId = $this->branch($data['branch_id'] ?? $booking['branch_id'] ?? $event['branch_id'] ?? null);
        $items = $this->items($data['items'] ?? [], (int) ($data['guest_count'] ?? $booking['attendee_count'] ?? 0));
        $id = Uuid::v7();

        Transaction::run(function () use ($id, $data, $booking, $event, $customer, $branchId, $items): void {
            (new CateringOrderModel())->insert([
                'id' => $id,
                'branch_id' => $branchId,
                'customer_id' => $customer['id'],
                'booking_id' => $booking['id'] ?? null,
                'event_id' => $event['id'] ?? null,
                'order_number' => $this->numbers->next('CAT'),
                'title' => trim((string) ($data['title'] ?? ($event['name'] ?? $booking['title'] ?? 'Catering for ' . $customer['name']))),
                'status' => 'draft',
                'guest_count' => isset($data['guest_count']) ? (int) $data['guest_count'] : ($booking['attendee_count'] ?? null),
                'currency' => $this->context->tenant()['currency'] ?? 'LSL',
                'total' => Money::amount(array_sum(array_map(static fn ($i) => Money::cents($i['total']), $items))),
                'notes' => $data['notes'] ?? null,
                'kitchen_notes' => $data['kitchen_notes'] ?? null,
                'created_by' => $this->context->userId(),
                'source' => in_array($data['source'] ?? null, CateringOrderModel::SOURCES, true) ? $data['source'] : 'internal',
            ]);
            $this->replaceItems($id, $branchId, $items);
            $this->replaceDietary($id, $data['dietary_requirements'] ?? []);
        });
        $this->audit->log('catering.order_created', 'catering_order', $id, null, ['booking_id' => $booking['id'] ?? null, 'total' => $this->load($id)['total']]);

        return $this->find($id);
    }

    public function update(string $id, array $data): array
    {
        $order = $this->load($id);
        if ($order['status'] !== 'draft') {
            throw new ConflictException('Only draft catering orders can be edited. Move it back to draft first.', [], 'CATERING_NOT_EDITABLE');
        }
        $update = array_intersect_key($data, array_flip(['title', 'guest_count', 'notes', 'kitchen_notes']));
        $items = array_key_exists('items', $data) ? $this->items($data['items'], (int) ($data['guest_count'] ?? $order['guest_count'] ?? 0)) : null;
        if ($items !== null) {
            $update['total'] = Money::amount(array_sum(array_map(static fn ($i) => Money::cents($i['total']), $items)));
        }
        Transaction::run(function () use ($id, $order, $update, $items, $data): void {
            if ($update !== []) {
                (new CateringOrderModel())->update($id, $update);
            }
            if ($items !== null) {
                $this->replaceItems($id, $order['branch_id'], $items);
            }
            if (array_key_exists('dietary_requirements', $data)) {
                $this->replaceDietary($id, $data['dietary_requirements']);
            }
        });
        $this->audit->log('catering.order_updated', 'catering_order', $id, ['total' => $order['total']], ['total' => $this->load($id)['total']]);

        return $this->find($id);
    }

    /**
     * Public package orders follow their booking: confirmed with it, cancelled
     * with it. Staff-created orders are never changed automatically.
     */
    public static function onBookingStatusChanged(array $event): void
    {
        $context = service('tenantContext');
        $to = $event['to'] ?? null;
        if (! in_array($to, ['confirmed', 'cancelled', 'no_show'], true) || ! $context->hasTenant() || ! service('moduleService')->isEnabled('catering', $context->tenantId())) {
            return;
        }
        $service = self::make();
        $orders = (new CateringOrderModel())->where('booking_id', $event['booking_id'] ?? '')->where('source', 'public_package')
            ->whereIn('status', $to === 'confirmed' ? ['draft'] : ['draft', 'confirmed'])->findAll();
        foreach ($orders as $order) {
            $service->transition($order['id'], $to === 'confirmed' ? 'confirmed' : 'cancelled');
        }
    }

    public function transition(string $id, string $to): array
    {
        $order = $this->load($id);
        if (! in_array($to, self::TRANSITIONS[$order['status']] ?? [], true)) {
            throw new ConflictException("A catering order cannot move from {$order['status']} to {$to}.", [], 'INVALID_CATERING_TRANSITION');
        }
        if ($to === 'confirmed' && (new CateringOrderItemModel())->where('order_id', $id)->countAllResults() === 0) {
            throw new ValidationException('Add at least one meal before confirming.', ['items' => 'No meals.']);
        }
        if ($to === 'draft' && $this->separateInvoice($id) !== null) {
            throw new ConflictException('This order has been invoiced and can no longer be edited.', [], 'CATERING_INVOICED');
        }
        $update = ['status' => $to];
        if ($to === 'confirmed') {
            $update['confirmed_at'] = date('Y-m-d H:i:s');
        }
        if ($to === 'cancelled') {
            $update['cancelled_at'] = date('Y-m-d H:i:s');
        }
        (new CateringOrderModel())->update($id, $update);
        $this->audit->log('catering.order_' . $to, 'catering_order', $id, ['status' => $order['status']], ['status' => $to]);

        return $this->find($id);
    }

    /** Separate invoice for a committed order (e.g. catering added after the booking was invoiced). */
    public function invoice(string $id): array
    {
        $order = $this->load($id);
        if (! in_array($order['status'], CateringOrderModel::COMMITTED, true)) {
            throw new ConflictException('Confirm the catering order before invoicing it.', [], 'CATERING_NOT_CONFIRMED');
        }
        service('moduleService')->requireEnabled($this->context->tenantId(), 'finance');
        $settings = \App\Modules\Finance\Services\FinanceSettings::current();
        $lines = (new \App\Modules\Finance\Services\LineCalculator($settings))->lines(array_map(
            [self::class, 'invoiceLine'],
            (new CateringOrderItemModel())->where('order_id', $id)->where('status !=', 'cancelled')->orderBy('service_date')->findAll(),
        ));

        return FinanceIntegration::invoices()->createFromSnapshot([
            'branch_id' => $order['branch_id'], 'customer_id' => $order['customer_id'], 'booking_id' => $order['booking_id'],
            'source_type' => 'catering_order', 'source_id' => $order['id'], 'generation_key' => 'catering_order:' . $order['id'],
            'currency' => $order['currency'], 'notes' => $order['title'],
        ], $lines);
    }

    /** Kitchen view: what to prepare, when, for whom, with dietary counts. */
    public function kitchen(string $date, array $filters = []): array
    {
        $orders = (new CateringOrderModel())->whereIn('status', CateringOrderModel::COMMITTED);
        foreach (['branch_id', 'event_id'] as $field) {
            if (! empty($filters[$field])) {
                $orders->where($field, $filters[$field]);
            }
        }
        $orders = array_column($orders->findAll(), null, 'id');
        if ($orders === []) {
            return ['date' => $date, 'items' => [], 'totals' => []];
        }
        $items = (new CateringOrderItemModel())->whereIn('order_id', array_keys($orders))->where('service_date', $date)->where('status !=', 'cancelled');
        if (! empty($filters['meal_type'])) {
            $items->where('meal_type', $filters['meal_type']);
        }
        $items = $items->orderBy('service_time')->orderBy('sort_order')->findAll();
        $dietary = (new DietaryRequirementModel())->whereIn('order_id', array_keys($orders))->findAll();
        $eventIds = array_values(array_filter(array_unique(array_column($orders, 'event_id'))));
        $events = $eventIds === [] || ! service('moduleService')->isEnabled('events') ? [] : array_column((new EventModel())->whereIn('id', $eventIds)->findAll(), 'name', 'id');
        $bookingIds = array_values(array_filter(array_unique(array_column($orders, 'booking_id'))));
        $bookings = $bookingIds === [] ? [] : array_column((new BookingModel())->whereIn('id', $bookingIds)->findAll(), 'booking_number', 'id');

        $rows = array_map(static function (array $item) use ($orders, $dietary, $events, $bookings): array {
            $order = $orders[$item['order_id']];
            $needs = array_values(array_filter($dietary, static fn ($d) => $d['order_id'] === $order['id'] && ($d['order_item_id'] === null || $d['order_item_id'] === $item['id'])));

            return [
                ...array_intersect_key($item, array_flip(['id', 'order_id', 'meal_type', 'description', 'service_date', 'service_time', 'location', 'quantity', 'status', 'notes'])),
                'order_number' => $order['order_number'],
                'title' => $order['title'],
                'event_name' => $events[$order['event_id']] ?? null,
                'booking_number' => $bookings[$order['booking_id']] ?? null,
                'kitchen_notes' => $order['kitchen_notes'],
                'dietary' => array_map(static fn ($d) => array_intersect_key($d, array_flip(['requirement', 'quantity', 'notes'])), $needs),
            ];
        }, $items);
        $totals = [];
        foreach ($rows as $row) {
            $totals[$row['meal_type']] = ($totals[$row['meal_type']] ?? 0) + (int) $row['quantity'];
        }

        return ['date' => $date, 'items' => $rows, 'totals' => $totals];
    }

    public function updateItemStatus(string $itemId, string $status): array
    {
        if (! in_array($status, ['pending', 'preparing', 'ready', 'served'], true)) {
            throw new ValidationException('Unknown status.', ['status' => 'Unknown status.']);
        }
        $item = (new CateringOrderItemModel())->find($itemId) ?? throw new NotFoundException('Meal not found.');
        $order = $this->load($item['order_id']);
        if (! in_array($order['status'], CateringOrderModel::COMMITTED, true)) {
            throw new ConflictException('Only confirmed orders are on the kitchen schedule.', [], 'CATERING_NOT_CONFIRMED');
        }
        (new CateringOrderItemModel())->update($itemId, ['status' => $status]);
        if ($order['status'] === 'confirmed' && in_array($status, ['preparing', 'ready', 'served'], true)) {
            (new CateringOrderModel())->update($order['id'], ['status' => 'in_preparation']);
        }
        if ($status === 'served' && (new CateringOrderItemModel())->where('order_id', $order['id'])->whereNotIn('status', ['served', 'cancelled'])->countAllResults() === 0) {
            (new CateringOrderModel())->update($order['id'], ['status' => 'completed']);
        }
        $this->audit->log('catering.item_status', 'catering_order_item', $itemId, ['status' => $item['status']], ['status' => $status]);

        return (new CateringOrderItemModel())->find($itemId);
    }

    /** Commercial line for one served meal (used by invoices and the booking line provider). */
    public static function invoiceLine(array $item): array
    {
        $quantity = match ($item['pricing_type']) {
            'fixed' => 1,
            'per_day' => max(1, (int) $item['days']),
            default => max(1, (int) $item['quantity']),
        };

        return [
            'item_type' => 'catering', 'reference_type' => 'catering_order_item', 'reference_id' => $item['id'],
            'description' => $item['description'],
            'detail' => trim($item['service_date'] . ' ' . substr((string) $item['service_time'], 0, 5)) . ' · ' . $item['quantity'] . ' guests',
            'quantity' => $quantity, 'unit' => $item['pricing_type'], 'unit_price' => (float) $item['unit_price'],
        ];
    }

    public function load(string $id): array
    {
        return (new CateringOrderModel())->find($id) ?? throw new NotFoundException('Catering order not found.');
    }

    private function items(mixed $input, int $guestCount): array
    {
        if (! is_array($input) || count($input) > 100) {
            throw new ValidationException('Too many meals.', ['items' => 'At most 100 meals.']);
        }
        $out = [];
        foreach (array_values($input) as $i => $item) {
            $key = "items.{$i}";
            $package = ! empty($item['meal_package_id']) ? ((new MealPackageModel())->where('active', 1)->find($item['meal_package_id']) ?? throw new ValidationException('Unknown meal package.', ["{$key}.meal_package_id" => 'Unknown package.'])) : null;
            $quantity = (int) ($item['quantity'] ?? $guestCount);
            $days = max(1, (int) ($item['days'] ?? 1));
            if ($quantity < 1 || $quantity > 100000) {
                throw new ValidationException('Each meal needs a guest/serving count.', ["{$key}.quantity" => 'Quantity is required.']);
            }
            if ($package !== null && $quantity < (int) $package['minimum_quantity']) {
                throw new ValidationException("{$package['name']} requires at least {$package['minimum_quantity']} guests.", ["{$key}.quantity" => 'Below the package minimum.']);
            }
            $pricingType = $package['pricing_type'] ?? 'custom';
            if ($package !== null && $pricingType !== 'custom') {
                $unitPrice = (float) $package['price'];
            } else {
                $unitPrice = filter_var($item['unit_price'] ?? null, FILTER_VALIDATE_FLOAT);
                if ($unitPrice === false || $unitPrice < 0) {
                    throw new ValidationException('Custom meals need a unit price.', ["{$key}.unit_price" => 'Unit price is required.']);
                }
            }
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) ($item['service_date'] ?? ''));
            if ($date === false) {
                throw new ValidationException('Each meal needs a service date.', ["{$key}.service_date" => 'Invalid date.']);
            }
            $time = isset($item['service_time']) && preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', (string) $item['service_time']) ? substr((string) $item['service_time'], 0, 5) . ':00' : null;
            $mealType = $item['meal_type'] ?? $package['meal_type'] ?? 'custom';
            if (! in_array($mealType, MenuModel::MEAL_TYPES, true)) {
                throw new ValidationException('Unknown meal type.', ["{$key}.meal_type" => 'Unknown meal type.']);
            }
            $description = trim((string) ($item['description'] ?? '')) ?: ($package['name'] ?? '');
            if ($description === '') {
                throw new ValidationException('Each meal needs a description.', ["{$key}.description" => 'Description is required.']);
            }
            $out[] = [
                'meal_package_id' => $package['id'] ?? null,
                'menu_id' => $item['menu_id'] ?? $package['menu_id'] ?? null,
                'meal_type' => $mealType,
                'description' => mb_substr($description, 0, 255),
                'service_date' => $date->format('Y-m-d'),
                'service_time' => $time,
                'location' => isset($item['location']) ? mb_substr((string) $item['location'], 0, 150) : null,
                'quantity' => $quantity,
                'days' => $days,
                'pricing_type' => $pricingType,
                'unit_price' => Money::round($unitPrice),
                'total' => Money::amount(CateringPricing::totalCents($pricingType, (float) $unitPrice, $quantity, $days)),
                'notes' => isset($item['notes']) ? mb_substr((string) $item['notes'], 0, 500) : null,
                'sort_order' => $i,
            ];
        }

        return $out;
    }

    private function replaceItems(string $orderId, string $branchId, array $items): void
    {
        (new CateringOrderItemModel())->where('order_id', $orderId)->delete();
        foreach ($items as $item) {
            (new CateringOrderItemModel())->insert(['order_id' => $orderId, 'branch_id' => $branchId, ...$item]);
        }
    }

    private function replaceDietary(string $orderId, mixed $input): void
    {
        (new DietaryRequirementModel())->where('order_id', $orderId)->delete();
        foreach (is_array($input) ? array_values($input) : [] as $i => $row) {
            $requirement = preg_replace('/[^a-z_]/', '', strtolower((string) ($row['requirement'] ?? '')));
            if ($requirement === '') {
                throw new ValidationException('Each dietary requirement needs a type.', ["dietary_requirements.{$i}.requirement" => 'Required.']);
            }
            (new DietaryRequirementModel())->insert([
                'order_id' => $orderId, 'requirement' => mb_substr($requirement, 0, 30), 'quantity' => max(1, (int) ($row['quantity'] ?? 1)),
                'notes' => isset($row['notes']) ? mb_substr((string) $row['notes'], 0, 500) : null,
            ]);
        }
    }

    private function separateInvoice(string $orderId): ?array
    {
        return db_connect()->table('invoices')->where('tenant_id', $this->context->requireTenantId())->where('source_type', 'catering_order')
            ->where('source_id', $orderId)->where('status !=', 'cancelled')->get()->getRowArray();
    }

    private function branch(?string $id): string
    {
        if ($id === null || $id === '') {
            $branch = (new BranchModel())->where('is_main', 1)->first() ?? (new BranchModel())->first();

            return $branch['id'] ?? throw new ValidationException('Select a branch.', ['branch_id' => 'Branch is required.']);
        }
        if (! $this->context->canAccessBranch($id) || (new BranchModel())->find($id) === null) {
            throw new ForbiddenException('Unknown or inaccessible branch.');
        }

        return $id;
    }

    private function presentMany(array $rows, bool $detail): array
    {
        if ($rows === []) {
            return [];
        }
        $customers = array_column((new CustomerModel())->whereIn('id', array_unique(array_column($rows, 'customer_id')))->findAll(), null, 'id');
        $ids = array_column($rows, 'id');
        $items = $detail ? (new CateringOrderItemModel())->whereIn('order_id', $ids)->orderBy('service_date')->orderBy('service_time')->findAll() : [];
        $dietary = $detail ? (new DietaryRequirementModel())->whereIn('order_id', $ids)->findAll() : [];

        return array_map(static function (array $order) use ($customers, $items, $dietary, $detail): array {
            unset($order['deleted_at'], $order['created_by']);
            $order['customer'] = isset($customers[$order['customer_id']]) ? CustomerService::present($customers[$order['customer_id']]) : null;
            if ($detail) {
                $order['items'] = array_values(array_filter($items, static fn ($i) => $i['order_id'] === $order['id']));
                $order['dietary_requirements'] = array_values(array_filter($dietary, static fn ($d) => $d['order_id'] === $order['id']));
            }

            return $order;
        }, $rows);
    }
}
