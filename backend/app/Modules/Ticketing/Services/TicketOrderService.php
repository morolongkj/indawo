<?php

namespace App\Modules\Ticketing\Services;

use App\Core\Audit\AuditService;
use App\Core\Exceptions\ConflictException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Exceptions\ValidationException;
use App\Core\Support\DocumentNumberService;
use App\Core\Support\Money;
use App\Core\Support\Paginator;
use App\Core\Support\Transaction;
use App\Core\Support\Uuid;
use App\Core\Tenancy\TenantContext;
use App\Modules\Customers\Models\CustomerModel;
use App\Modules\Customers\Services\CustomerService;
use App\Modules\Events\Models\EventAttendeeModel;
use App\Modules\Events\Models\EventModel;
use App\Modules\Events\Services\EventService;
use App\Modules\Finance\Models\InvoiceModel;
use App\Modules\Finance\Services\FinanceIntegration;
use App\Modules\Payments\Models\PaymentModel;
use App\Modules\Payments\Services\Payments;
use App\Modules\Ticketing\Models\TicketModel;
use App\Modules\Ticketing\Models\TicketOrderModel;
use App\Modules\Ticketing\Models\TicketTypeModel;
use CodeIgniter\Events\Events;

/**
 * Ticket orders.
 *
 *   order:  reserved → paid | expired | cancelled;  paid → refunded / cancelled
 *   ticket: reserved → issued (on payment) → checked_in;  cancelled / refunded
 *
 * Inventory is held with a conditional UPDATE (sold_count + n <= capacity),
 * which is atomic on every engine, so concurrent buyers cannot oversell.
 * Paid orders are settled through a Finance invoice; Payments drives the
 * reserved → paid transition via the invoice.settlementChanged event.
 */
final class TicketOrderService
{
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
        $model = new TicketOrderModel();
        foreach (['event_id', 'customer_id', 'status', 'source'] as $field) {
            if (! empty($filters[$field])) {
                $model->where($field, $filters[$field]);
            }
        }
        $page = Paginator::paginate($model, $params, ['order_number', 'buyer_name', 'buyer_email'], ['order_number', 'status', 'total', 'created_at']);
        $page['items'] = array_map(fn ($o) => $this->present($o, false), $page['items']);

        return $page;
    }

    public function find(string $id): array
    {
        return $this->present($this->load($id), true);
    }

    /**
     * @param array $data event_id, items[{ticket_type_id, quantity}], customer_id | buyer{name,email,phone},
     *                    attendees[{name,email}]?, source, idempotency_key?, payment{provider, external_reference}?
     */
    public function create(array $data, bool $public = false): array
    {
        if (! empty($data['idempotency_key']) && ($existing = (new TicketOrderModel())->where('idempotency_key', $data['idempotency_key'])->first()) !== null) {
            return $this->find($existing['id']);
        }
        $event = (new EventModel())->find((string) ($data['event_id'] ?? '')) ?? throw new NotFoundException('Event not found.');
        if ($public && $event['status'] === 'sold_out') {
            throw new ConflictException('This event is sold out.', [], 'TICKETS_SOLD_OUT');
        }
        $allowed = $public ? ['registration_open'] : ['published', 'registration_open', 'sold_out', 'in_progress'];
        if (! in_array($event['status'], $allowed, true) || ($public && $event['visibility'] === 'private')) {
            throw new ConflictException('Tickets are not on sale for this event.', [], 'TICKETS_NOT_ON_SALE');
        }
        $now = date('Y-m-d H:i:s');
        if ($public && (($event['registration_opens_at'] !== null && $event['registration_opens_at'] > $now) || ($event['registration_closes_at'] !== null && $event['registration_closes_at'] < $now))) {
            throw new ConflictException('Registration is closed for this event.', [], 'TICKETS_NOT_ON_SALE');
        }
        $lines = $this->lines($event, $data['items'] ?? null, $public);
        $quantity = array_sum(array_column($lines, 'quantity'));
        $customer = $this->customer($data, $public);
        $this->assertCustomerLimits($customer['id'], $lines);
        $attendees = array_values(is_array($data['attendees'] ?? null) ? $data['attendees'] : []);
        $config = service('moduleService')->configuration($this->context->requireTenantId(), 'ticketing');

        $orderId = Transaction::run(function () use ($event, $lines, $quantity, $customer, $attendees, $data, $public, $config): string {
            foreach ($lines as $line) {
                $this->reserveInventory($line['type'], $line['quantity']);
            }
            $this->assertEventCapacity($event, $quantity);

            $orderId = Uuid::v7();
            $orderNumber = $this->numbers->next('TKO');
            $totalCents = array_sum(array_map(static fn ($l) => Money::cents($l['type']['price']) * $l['quantity'], $lines));
            (new TicketOrderModel())->insert([
                'id' => $orderId,
                'branch_id' => $event['branch_id'],
                'event_id' => $event['id'],
                'customer_id' => $customer['id'],
                'order_number' => $orderNumber,
                'status' => 'reserved',
                'source' => $public ? (\App\Modules\Marketplace\Services\MarketplaceReferral::isValid($this->context->requireTenantId(), $data['marketplace_ref'] ?? null) ? 'marketplace' : 'public') : 'internal',
                'quantity' => $quantity,
                'total' => Money::amount($totalCents),
                'currency' => $lines[0]['type']['currency'],
                'buyer_name' => $customer['display_name'] ?? $customer['name'],
                'buyer_email' => $customer['email'],
                'buyer_phone' => $customer['phone'],
                'idempotency_key' => $data['idempotency_key'] ?? null,
                'reserved_until' => date('Y-m-d H:i:s', strtotime('+' . max(5, (int) ($config['reservation_minutes'] ?? 30)) . ' minutes')),
                'created_by' => $this->context->userId(),
            ]);
            $sequence = 1;
            foreach ($lines as $line) {
                for ($i = 0; $i < $line['quantity']; $i++) {
                    $attendee = $attendees[$sequence - 1] ?? [];
                    (new TicketModel())->insert([
                        'order_id' => $orderId,
                        'event_id' => $event['id'],
                        'ticket_type_id' => $line['type']['id'],
                        'customer_id' => $customer['id'],
                        'ticket_number' => sprintf('%s-%02d', $orderNumber, $sequence++),
                        'code' => TicketCodec::newCode(),
                        'status' => 'reserved',
                        'price' => $line['type']['price'],
                        'attendee_name' => mb_substr(trim((string) ($attendee['name'] ?? '')), 0, 150) ?: ($customer['display_name'] ?? $customer['name']),
                        'attendee_email' => isset($attendee['email']) && filter_var($attendee['email'], FILTER_VALIDATE_EMAIL) ? strtolower((string) $attendee['email']) : $customer['email'],
                    ]);
                }
            }
            $this->audit->log('ticket_order.created', 'ticket_order', $orderId, null, ['event_id' => $event['id'], 'quantity' => $quantity, 'total' => Money::amount($totalCents)]);

            if ($totalCents === 0) {
                $this->markPaid($orderId);
            } else {
                $invoice = FinanceIntegration::invoices()->createFromSnapshot([
                    'branch_id' => $event['branch_id'],
                    'customer_id' => $customer['id'],
                    'source_type' => 'ticket_order',
                    'source_id' => $orderId,
                    'generation_key' => 'ticket_order:' . $orderId,
                    'currency' => $lines[0]['type']['currency'],
                    'due_date' => date('Y-m-d'),
                    'notes' => 'Tickets for ' . $event['name'],
                ], $this->invoiceLines($event, $lines));
                (new InvoiceModel())->update($invoice['id'], ['deposit_amount' => $invoice['total']]);
                (new TicketOrderModel())->update($orderId, ['invoice_id' => $invoice['id']]);
                if (! $public && ! empty($data['payment']['provider'])) {
                    Payments::service()->record([
                        'provider' => $data['payment']['provider'], 'invoice_id' => $invoice['id'], 'amount' => $invoice['total'],
                        'external_reference' => $data['payment']['external_reference'] ?? null,
                    ]);
                }
            }

            return $orderId;
        });
        $this->syncSoldOut($event['id']);

        return $this->find($orderId);
    }

    /** reserved → paid: tickets are issued and attendees registered. Idempotent. */
    public function markPaid(string $orderId): void
    {
        $order = $this->load($orderId);
        if ($order['status'] !== 'reserved') {
            return;
        }
        Transaction::run(function () use ($order): void {
            $affected = db_connect()->table('ticket_orders')
                ->where('id', $order['id'])->where('tenant_id', $this->context->requireTenantId())->where('status', 'reserved')
                ->update(['status' => 'paid', 'paid_at' => date('Y-m-d H:i:s'), 'reserved_until' => null, 'updated_at' => date('Y-m-d H:i:s')]);
            if (! $affected || db_connect()->affectedRows() === 0) {
                return;
            }
            $events = EventService::make();
            foreach ((new TicketModel())->where('order_id', $order['id'])->where('status', 'reserved')->findAll() as $ticket) {
                (new TicketModel())->update($ticket['id'], ['status' => 'issued', 'issued_at' => date('Y-m-d H:i:s')]);
                $events->registerAttendee($order['event_id'], [
                    'name' => $ticket['attendee_name'] ?? $order['buyer_name'], 'email' => $ticket['attendee_email'], 'customer_id' => $order['customer_id'],
                ], 'ticket', $ticket['id']);
            }
            $this->audit->log('ticket_order.paid', 'ticket_order', $order['id'], ['status' => 'reserved'], ['status' => 'paid']);
            Events::trigger('ticket.issued', ['order_id' => $order['id']]);
        });
    }

    /** Listener for invoice.settlementChanged: a paid ticket invoice issues the tickets. */
    public static function onInvoiceSettlement(array $event): void
    {
        $context = service('tenantContext');
        if (($event['to'] ?? null) !== 'paid' || ! $context->hasTenant() || ! service('moduleService')->isEnabled('ticketing', $context->tenantId())) {
            return;
        }
        $invoice = (new InvoiceModel())->find($event['invoice_id']);
        if ($invoice === null || $invoice['source_type'] !== 'ticket_order' || $invoice['source_id'] === null) {
            return;
        }
        self::make()->markPaid($invoice['source_id']);
    }

    /** Cancels an unpaid order, or cancels and refunds a paid one in full. */
    public function cancel(string $orderId, string $reason): array
    {
        Transaction::run(function () use ($orderId, $reason): void {
            $order = $this->load($orderId);
            if (! in_array($order['status'], ['reserved', 'paid'], true)) {
                throw new ConflictException('This order is already closed.', [], 'INVALID_ORDER_TRANSITION');
            }
            if ((new TicketModel())->where('order_id', $orderId)->where('status', 'checked_in')->countAllResults() > 0) {
                throw new ConflictException('Tickets on this order have already been used.', [], 'TICKETS_USED');
            }
            $refunded = false;
            if ($order['invoice_id'] !== null) {
                $refunded = $this->reverseInvoice($order['invoice_id'], $reason);
            }
            $finalStatus = $refunded ? 'refunded' : 'cancelled';
            $this->release($order, $finalStatus === 'refunded' ? 'refunded' : 'cancelled');
            (new TicketOrderModel())->update($orderId, ['status' => $finalStatus, 'cancelled_at' => date('Y-m-d H:i:s'), 'reserved_until' => null]);
            $this->audit->log('ticket_order.' . $finalStatus, 'ticket_order', $orderId, ['status' => $order['status']], ['status' => $finalStatus, 'reason' => $reason]);
            Events::trigger('ticket.orderClosed', ['order_id' => $orderId, 'status' => $finalStatus]);
        });
        $this->syncSoldOut($this->load($orderId)['event_id']);

        return $this->find($orderId);
    }

    /** Scheduled: unpaid reservations past their hold release inventory. */
    public function expireDue(): int
    {
        $due = (new TicketOrderModel())->where('status', 'reserved')->where('reserved_until <', date('Y-m-d H:i:s'))->findAll();
        $count = 0;
        foreach ($due as $order) {
            $invoice = $order['invoice_id'] ? (new InvoiceModel())->find($order['invoice_id']) : null;
            if ($invoice !== null && Money::cents($invoice['amount_paid']) > 0) {
                continue; // money is in flight — leave it for staff.
            }
            if ($invoice !== null && (new PaymentModel())->where('invoice_id', $invoice['id'])->where('status', 'awaiting_review')->countAllResults() > 0) {
                continue; // proof uploaded, awaiting review.
            }
            Transaction::run(function () use ($order, $invoice): void {
                $this->release($order, 'cancelled');
                (new TicketOrderModel())->update($order['id'], ['status' => 'expired', 'reserved_until' => null]);
                if ($invoice !== null && in_array($invoice['status'], InvoiceModel::RECEIVABLE_STATUSES, true)) {
                    FinanceIntegration::invoices()->cancel($invoice['id'], 'Ticket reservation expired');
                }
                $this->audit->log('ticket_order.expired', 'ticket_order', $order['id'], ['status' => 'reserved'], ['status' => 'expired']);
            });
            $this->syncSoldOut($order['event_id']);
            $count++;
        }

        return $count;
    }

    public function tickets(array $params, array $filters = []): array
    {
        $model = new TicketModel();
        foreach (['event_id', 'customer_id', 'order_id', 'status', 'ticket_type_id'] as $field) {
            if (! empty($filters[$field])) {
                $model->where($field, $filters[$field]);
            }
        }
        $page = Paginator::paginate($model, $params, ['ticket_number', 'attendee_name', 'attendee_email'], ['ticket_number', 'status', 'created_at', 'checked_in_at'], 'ticket_number');
        $types = array_column((new TicketTypeModel())->select('id, name, kind')->findAll(), null, 'id');
        $page['items'] = array_map(static fn ($t) => [...array_diff_key($t, ['code' => 1]), 'ticket_type' => $types[$t['ticket_type_id']] ?? null], $page['items']);

        return $page;
    }

    /** Ticket with its signed QR, for the holder (portal) or staff reissue. */
    public function ticketWithQr(string $ticketId, ?string $customerId = null): array
    {
        $ticket = (new TicketModel())->find($ticketId) ?? throw new NotFoundException('Ticket not found.');
        if ($customerId !== null && $ticket['customer_id'] !== $customerId) {
            throw new NotFoundException('Ticket not found.');
        }
        $event = (new EventModel())->find($ticket['event_id']);
        $type = (new TicketTypeModel())->find($ticket['ticket_type_id']);
        $out = array_diff_key($ticket, ['code' => 1]);
        $out['event'] = $event ? array_intersect_key($event, array_flip(['id', 'name', 'slug', 'starts_at', 'ends_at', 'venue_name', 'city'])) : null;
        $out['ticket_type'] = $type ? array_intersect_key($type, array_flip(['id', 'name', 'kind'])) : null;
        if (in_array($ticket['status'], ['issued', 'checked_in'], true)) {
            $out['qr_payload'] = TicketCodec::payload($this->context->requireTenantId(), $ticket['code']);
            $out['qr_image'] = TicketCodec::qrDataUri($out['qr_payload']);
        }

        return $out;
    }

    public function ticketPdf(string $ticketId, ?string $customerId = null): array
    {
        $ticket = $this->ticketWithQr($ticketId, $customerId);
        if (! isset($ticket['qr_image'])) {
            throw new ConflictException('This ticket has not been issued.', [], 'TICKET_NOT_ISSUED');
        }
        $bytes = (new \App\Core\Pdf\PdfRenderer())->render('ticket', [
            'org' => \App\Core\Pdf\PdfRenderer::organisation($this->context->tenant() ?? []),
            'ticket' => $ticket,
        ]);

        return [$bytes, $ticket['ticket_number'] . '.pdf'];
    }

    public function load(string $id): array
    {
        return (new TicketOrderModel())->find($id) ?? throw new NotFoundException('Ticket order not found.');
    }

    private function lines(array $event, mixed $items, bool $public): array
    {
        if (! is_array($items) || $items === [] || count($items) > 20) {
            throw new ValidationException('Select at least one ticket.', ['items' => 'Select at least one ticket.']);
        }
        $lines = [];
        $currency = null;
        foreach (array_values($items) as $i => $item) {
            $quantity = filter_var($item['quantity'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]);
            $type = (new TicketTypeModel())->where('event_id', $event['id'])->find((string) ($item['ticket_type_id'] ?? '')) ?? throw new ValidationException('Unknown ticket type.', ["items.{$i}.ticket_type_id" => 'Unknown ticket type.']);
            if ($quantity === false) {
                throw new ValidationException('Invalid ticket quantity.', ["items.{$i}.quantity" => 'Choose between 1 and 100.']);
            }
            if ($type['status'] !== 'active' || ($public && $type['kind'] === 'complimentary')) {
                throw new ConflictException("{$type['name']} tickets are not available.", [], 'TICKET_TYPE_UNAVAILABLE');
            }
            $now = date('Y-m-d H:i:s');
            if (($type['sale_starts_at'] !== null && $type['sale_starts_at'] > $now) || ($type['sale_ends_at'] !== null && $type['sale_ends_at'] < $now)) {
                throw new ConflictException("{$type['name']} tickets are not on sale right now.", [], 'TICKET_SALE_CLOSED');
            }
            if ($quantity > (int) $type['max_per_order']) {
                throw new ValidationException("You can buy at most {$type['max_per_order']} {$type['name']} tickets per order.", ["items.{$i}.quantity" => 'Too many tickets.']);
            }
            if ($currency !== null && $currency !== $type['currency']) {
                throw new ValidationException('All tickets in an order must use the same currency.', ['items' => 'Mixed currencies.']);
            }
            $currency = $type['currency'];
            $lines[] = ['type' => $type, 'quantity' => $quantity];
        }

        return $lines;
    }

    private function customer(array $data, bool $public): array
    {
        $customers = new CustomerService($this->context, $this->audit);
        if (! $public && ! empty($data['customer_id'])) {
            return CustomerService::present((new CustomerModel())->find($data['customer_id']) ?? throw new ValidationException('Unknown customer.', ['customer_id' => 'Unknown customer.']));
        }
        $buyer = is_array($data['buyer'] ?? null) ? $data['buyer'] : [];
        $name = trim((string) ($buyer['name'] ?? ''));
        $email = strtolower(trim((string) ($buyer['email'] ?? '')));
        if (mb_strlen($name) < 2 || mb_strlen($name) > 150 || ! filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 191) {
            throw new ValidationException('Please provide your name and a valid email address.', ['buyer.name' => 'Name is required.', 'buyer.email' => 'A valid email is required.']);
        }
        $phone = isset($buyer['phone']) ? mb_substr(trim((string) $buyer['phone']), 0, 50) : null;

        return $customers->resolvePublic($name, $email, $phone, $public ? 'public_booking_page' : 'internal');
    }

    private function assertCustomerLimits(string $customerId, array $lines): void
    {
        foreach ($lines as $line) {
            $limit = $line['type']['max_per_customer'];
            if ($limit === null) {
                continue;
            }
            $held = (new TicketModel())->where('customer_id', $customerId)->where('ticket_type_id', $line['type']['id'])->whereIn('status', TicketModel::LIVE_STATUSES)->countAllResults();
            if ($held + $line['quantity'] > (int) $limit) {
                throw new ConflictException("You can hold at most {$limit} {$line['type']['name']} tickets.", [], 'TICKET_LIMIT_REACHED');
            }
        }
    }

    /** Atomic conditional increment: fails instead of overselling. */
    private function reserveInventory(array $type, int $quantity): void
    {
        $db = db_connect();
        $sql = 'UPDATE ticket_types SET sold_count = sold_count + ?, updated_at = ? WHERE id = ? AND tenant_id = ? AND (capacity IS NULL OR sold_count + ? <= capacity)';
        $db->query($sql, [$quantity, date('Y-m-d H:i:s'), $type['id'], $this->context->requireTenantId(), $quantity]);
        if ($db->affectedRows() !== 1) {
            throw new ConflictException("Not enough {$type['name']} tickets remain.", ['ticket_type_id' => $type['id']], 'TICKETS_SOLD_OUT');
        }
    }

    private function assertEventCapacity(array $event, int $quantity): void
    {
        if ($event['capacity'] === null) {
            return;
        }
        $live = (new TicketModel())->where('event_id', $event['id'])->whereIn('status', TicketModel::LIVE_STATUSES)->countAllResults();
        if ($live + $quantity > (int) $event['capacity']) {
            throw new ConflictException('This event is sold out.', [], 'TICKETS_SOLD_OUT');
        }
    }

    private function release(array $order, string $ticketStatus): void
    {
        $live = (new TicketModel())->where('order_id', $order['id'])->whereIn('status', ['reserved', 'paid', 'issued'])->findAll();
        $perType = [];
        foreach ($live as $ticket) {
            $perType[$ticket['ticket_type_id']] = ($perType[$ticket['ticket_type_id']] ?? 0) + 1;
            (new TicketModel())->update($ticket['id'], ['status' => $ticketStatus, 'cancelled_at' => date('Y-m-d H:i:s')]);
            (new EventAttendeeModel())->where('ticket_id', $ticket['id'])->set(['status' => 'cancelled'])->update();
        }
        foreach ($perType as $typeId => $count) {
            db_connect()->query('UPDATE ticket_types SET sold_count = CASE WHEN sold_count >= ? THEN sold_count - ? ELSE 0 END WHERE id = ? AND tenant_id = ?', [$count, $count, $typeId, $this->context->requireTenantId()]);
        }
    }

    /** Refunds every settled payment on the ticket invoice and credits it fully. Returns true if money was returned. */
    private function reverseInvoice(string $invoiceId, string $reason): bool
    {
        $invoices = FinanceIntegration::invoices();
        $invoice = $invoices->load($invoiceId);
        $refunded = false;
        if (Money::cents($invoice['amount_paid']) - Money::cents($invoice['amount_refunded']) > 0) {
            service('moduleService')->requireEnabled($this->context->tenantId(), 'payments');
            $payments = Payments::service();
            foreach ((new PaymentModel())->where('invoice_id', $invoiceId)->whereIn('status', ['completed', 'partially_refunded'])->findAll() as $payment) {
                $refundable = Money::cents($payment['amount']) - Money::cents($payment['amount_refunded']);
                if ($refundable > 0) {
                    $payments->refund($payment['id'], Money::amount($refundable), $reason, 'ticket-refund:' . $payment['id']);
                    $refunded = true;
                }
            }
            $invoice = $invoices->load($invoiceId);
        }
        $creditable = Money::cents($invoice['total']) - Money::cents($invoice['amount_credited']);
        if ($refunded && $creditable > 0) {
            FinanceIntegration::creditNotes()->issue($invoiceId, Money::amount($creditable), $reason);
        } elseif (in_array($invoice['status'], InvoiceModel::RECEIVABLE_STATUSES, true)) {
            $invoices->cancel($invoiceId, $reason);
        }

        return $refunded;
    }

    private function invoiceLines(array $event, array $lines): array
    {
        return array_map(static function (array $line) use ($event): array {
            $priceCents = Money::cents($line['type']['price']);
            $total = Money::amount($priceCents * $line['quantity']);

            return [
                'item_type' => 'ticket', 'reference_type' => 'ticket_type', 'reference_id' => $line['type']['id'],
                'description' => $line['type']['name'] . ' ticket', 'detail' => $event['name'] . ' · ' . substr($event['starts_at'], 0, 10),
                'quantity' => $line['quantity'], 'unit' => 'ticket', 'unit_price' => $line['type']['price'], 'discount' => 0,
                'tax_rate' => 0, 'tax' => 0, 'subtotal' => $total, 'total' => $total, 'metadata' => null,
            ];
        }, $lines);
    }

    private function syncSoldOut(string $eventId): void
    {
        $event = (new EventModel())->find($eventId);
        if ($event === null) {
            return;
        }
        $types = (new TicketTypeModel())->where('event_id', $eventId)->where('status', 'active')->where('kind !=', 'complimentary')->findAll();
        $typesFull = $types !== [] && array_filter($types, static fn ($t) => $t['capacity'] === null || (int) $t['sold_count'] < (int) $t['capacity']) === [];
        $eventFull = $event['capacity'] !== null && (new TicketModel())->where('event_id', $eventId)->whereIn('status', TicketModel::LIVE_STATUSES)->countAllResults() >= (int) $event['capacity'];
        EventService::make()->syncSoldOut($eventId, $typesFull || $eventFull);
    }

    private function present(array $order, bool $detail): array
    {
        unset($order['idempotency_key'], $order['created_by']);
        $order['event'] = ($e = (new EventModel())->find($order['event_id'])) ? array_intersect_key($e, array_flip(['id', 'name', 'starts_at', 'status'])) : null;
        if ($detail) {
            $types = array_column((new TicketTypeModel())->where('event_id', $order['event_id'])->findAll(), 'name', 'id');
            $order['tickets'] = array_map(static fn ($t) => [...array_diff_key($t, ['code' => 1]), 'ticket_type_name' => $types[$t['ticket_type_id']] ?? null], (new TicketModel())->where('order_id', $order['id'])->orderBy('ticket_number')->findAll());
            $order['invoice'] = $order['invoice_id'] ? (new InvoiceModel())->select('id, invoice_number, status, total, balance_due')->find($order['invoice_id']) : null;
        }

        return $order;
    }
}
