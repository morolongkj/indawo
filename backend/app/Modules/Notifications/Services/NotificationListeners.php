<?php

namespace App\Modules\Notifications\Services;

use App\Core\Support\Money;
use App\Modules\Customers\Models\CustomerModel;
use App\Modules\Customers\Services\CustomerService;
use App\Modules\Portal\Services\PortalAccessService;

/**
 * Domain event → notification mapping. Every handler is defensive: a
 * notification problem is logged and never fails the business action.
 */
final class NotificationListeners
{
    public static function register(): void
    {
        $map = [
            'booking.statusChanged' => 'bookingStatus', 'quotation.sent' => 'quotationSent', 'quotation.accepted' => 'quotationAccepted',
            'receipt.issued' => 'receiptIssued', 'payment.proofUploaded' => 'proofUploaded', 'payment.rejected' => 'paymentRejected',
            'invoice.overdue' => 'invoiceOverdue', 'ticket.issued' => 'ticketsIssued', 'housekeeping.taskAssigned' => 'housekeepingAssigned',
            'operations.taskAssigned' => 'operationsAssigned',
        ];
        foreach ($map as $event => $method) {
            \CodeIgniter\Events\Events::on($event, static function (array $payload) use ($method): void {
                $context = service('tenantContext');
                if (! $context->hasTenant() || ! service('moduleService')->isEnabled('notifications', $context->tenantId())) {
                    return;
                }
                try {
                    self::$method($payload);
                } catch (\Throwable $e) {
                    log_message('error', 'Notification listener {method} failed: {message}', ['method' => $method, 'message' => $e->getMessage()]);
                }
            });
        }
        // Deliver queued messages after the response has been sent.
        \CodeIgniter\Events\Events::on('post_system', static function (): void {
            if (ENVIRONMENT !== 'testing' && db_connect()->tableExists('notification_messages')) {
                NotificationService::flushQueue(20);
            }
        });
    }

    private static function bookingStatus(array $e): void
    {
        $booking = db_connect()->table('bookings')->where('id', $e['booking_id'])->where('tenant_id', service('tenantContext')->requireTenantId())->get()->getRowArray();
        if ($booking === null) {
            return;
        }
        $customer = self::customer($booking['customer_id']);
        $vars = [
            'customer_name' => $customer['display_name'] ?? '', 'booking_reference' => $booking['booking_number'], 'booking_title' => $booking['title'],
            'start' => substr((string) $booking['starts_at'], 0, 16), 'end' => substr((string) $booking['ends_at'], 0, 16),
            'amount' => Money::format($booking['total'], $booking['currency']), 'portal_link' => self::link($booking['customer_id'], 'booking:' . $booking['id']),
        ];
        $notify = static fn (string $key, array $recipients) => NotificationService::make()->notify($key, $vars, $recipients, 'booking', $booking['id'], '/bookings');
        $public = in_array($booking['source'], ['public_booking_page', 'marketplace', 'api'], true);

        if ($e['from'] === 'draft' && $public && $e['to'] !== 'cancelled') {
            $notify('booking.received', ['customer' => $customer]);
            $notify('booking.new_request', ['permission' => 'booking.approve']);
        }
        if ($e['to'] === 'awaiting_payment' && $e['from'] !== 'draft') {
            $notify('booking.approved', ['customer' => $customer]);
        } elseif ($e['to'] === 'confirmed' && ! ($e['from'] === 'draft' && $public)) {
            $notify('booking.confirmed', ['customer' => $customer]);
        } elseif ($e['to'] === 'cancelled') {
            $notify('booking.cancelled', ['customer' => $customer]);
        }
    }

    private static function quotationSent(array $e): void
    {
        $q = self::row('quotations', $e['quotation_id']);
        NotificationService::make()->notify('quotation.sent', [
            'customer_name' => self::customer($q['customer_id'])['display_name'] ?? '', 'quotation_number' => $q['quotation_number'],
            'amount' => Money::format($q['total'], $q['currency']), 'valid_until' => (string) $q['valid_until'], 'portal_link' => self::link($q['customer_id'], 'quotation:' . $q['id']),
        ], ['customer' => self::customer($q['customer_id'])], 'quotation', $q['id']);
    }

    private static function quotationAccepted(array $e): void
    {
        $q = self::row('quotations', $e['quotation_id']);
        NotificationService::make()->notify('quotation.accepted', [
            'customer_name' => self::customer($q['customer_id'])['display_name'] ?? '', 'quotation_number' => $q['quotation_number'], 'amount' => Money::format($q['total'], $q['currency']),
        ], ['permission' => 'finance.view'], 'quotation', $q['id'], '/finance/quotations');
    }

    private static function receiptIssued(array $e): void
    {
        $receipt = self::row('receipts', $e['receipt_id']);
        $snapshot = json_decode((string) $receipt['snapshot'], true) ?: [];
        NotificationService::make()->notify('payment.received', [
            'customer_name' => $snapshot['customer_name'] ?? '', 'amount' => Money::format($receipt['amount'], $receipt['currency']),
            'invoice_number' => $snapshot['invoice_number'] ?? '—', 'receipt_number' => $receipt['receipt_number'],
            'balance' => Money::format($receipt['balance_after'] ?? 0, $receipt['currency']),
            'portal_link' => $receipt['invoice_id'] ? self::link($receipt['customer_id'], 'invoice:' . $receipt['invoice_id']) : '',
        ], ['customer' => self::customer($receipt['customer_id'])], 'receipt', $receipt['id']);
    }

    private static function proofUploaded(array $e): void
    {
        $p = self::row('payments', $e['payment_id']);
        NotificationService::make()->notify('payment.proof_uploaded', [
            'customer_name' => self::customer($p['customer_id'])['display_name'] ?? '', 'amount' => Money::format($p['amount'], $p['currency']), 'payment_number' => $p['payment_number'],
        ], ['permission' => 'payment.approve'], 'payment', $p['id'], '/finance/payments');
    }

    private static function paymentRejected(array $e): void
    {
        $p = self::row('payments', $e['payment_id']);
        NotificationService::make()->notify('payment.rejected', [
            'customer_name' => self::customer($p['customer_id'])['display_name'] ?? '', 'amount' => Money::format($p['amount'], $p['currency']),
            'payment_number' => $p['payment_number'], 'reason' => (string) $p['rejection_reason'],
            'portal_link' => $p['invoice_id'] ? self::link($p['customer_id'], 'invoice:' . $p['invoice_id']) : '',
        ], ['customer' => self::customer($p['customer_id'])], 'payment', $p['id']);
    }

    private static function invoiceOverdue(array $e): void
    {
        $i = self::row('invoices', $e['invoice_id']);
        NotificationService::make()->notify('invoice.balance_due', [
            'customer_name' => self::customer($i['customer_id'])['display_name'] ?? '', 'invoice_number' => (string) $i['invoice_number'],
            'balance' => Money::format($i['balance_due'], $i['currency']), 'due_date' => (string) $i['due_date'], 'portal_link' => self::link($i['customer_id'], 'invoice:' . $i['id']),
        ], ['customer' => self::customer($i['customer_id'])], 'invoice', $i['id']);
    }

    private static function ticketsIssued(array $e): void
    {
        $order = self::row('ticket_orders', $e['order_id']);
        $event = self::row('events', $order['event_id']);
        NotificationService::make()->notify('ticket.issued', [
            'customer_name' => $order['buyer_name'], 'event_name' => $event['name'] ?? '', 'event_date' => substr((string) ($event['starts_at'] ?? ''), 0, 16),
            'quantity' => (string) $order['quantity'], 'portal_link' => self::link($order['customer_id'], 'ticket_order:' . $order['id']),
        ], ['customer' => self::customer($order['customer_id'])], 'ticket_order', $order['id']);
    }

    private static function housekeepingAssigned(array $e): void
    {
        NotificationService::make()->notify('housekeeping.task_assigned', [
            'task_type' => str_replace('_', ' ', (string) ($e['task_type'] ?? 'task')), 'room' => (string) ($e['room'] ?? ''), 'priority' => (string) ($e['priority'] ?? 'normal'),
        ], ['users' => [$e['assigned_to']]], 'housekeeping_task', $e['task_id'], '/housekeeping');
    }

    private static function operationsAssigned(array $e): void
    {
        NotificationService::make()->notify('operations.task_assigned', [
            'task_title' => (string) $e['title'], 'due_at' => (string) ($e['due_at'] ?? 'not set'), 'priority' => (string) ($e['priority'] ?? 'normal'),
        ], ['users' => [$e['assigned_to']]], 'operational_task', $e['task_id'], '/operations/tasks');
    }

    private static function customer(?string $id): ?array
    {
        $row = $id ? (new CustomerModel())->find($id) : null;

        return $row ? CustomerService::present($row) : null;
    }

    private static function row(string $table, string $id): array
    {
        return db_connect()->table($table)->where('id', $id)->where('tenant_id', service('tenantContext')->requireTenantId())->get()->getRowArray()
            ?? throw new \RuntimeException("{$table} {$id} not found");
    }

    private static function link(string $customerId, string $scope): string
    {
        return PortalAccessService::make()->linkFor($customerId, $scope);
    }
}
