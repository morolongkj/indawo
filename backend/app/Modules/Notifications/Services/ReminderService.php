<?php

namespace App\Modules\Notifications\Services;

use App\Modules\Customers\Models\CustomerModel;
use App\Modules\Customers\Services\CustomerService;

/** Scheduled reminders (check-in, check-out, events). Each is sent once per record. */
final class ReminderService
{
    public static function run(): int
    {
        $context = service('tenantContext');
        if (! service('moduleService')->isEnabled('notifications', $context->tenantId())) {
            return 0;
        }
        $sent = 0;
        $db = db_connect();
        $tenantId = $context->requireTenantId();
        $tomorrow = date('Y-m-d', strtotime('+1 day'));
        $today = date('Y-m-d');

        if (service('moduleService')->isEnabled('accommodation')) {
            foreach ($db->table('accommodation_stays s')->select('s.id, s.customer_id, s.check_in_date, s.check_out_date, b.booking_number')
                ->join('bookings b', 'b.id = s.booking_id')->where('s.tenant_id', $tenantId)->whereIn('s.status', ['reserved', 'confirmed'])
                ->where('s.check_in_date', $tomorrow)->get()->getResultArray() as $stay) {
                $sent += self::once('stay.checkin_reminder', 'stay', $stay['id'], $stay['customer_id'], [
                    'booking_reference' => $stay['booking_number'], 'check_in' => $stay['check_in_date'], 'check_out' => $stay['check_out_date'],
                ]);
            }
            foreach ($db->table('accommodation_stays s')->select('s.id, s.customer_id, s.check_out_date, b.booking_number')
                ->join('bookings b', 'b.id = s.booking_id')->where('s.tenant_id', $tenantId)->where('s.status', 'checked_in')
                ->where('s.check_out_date', $today)->get()->getResultArray() as $stay) {
                $sent += self::once('stay.checkout_reminder', 'stay', $stay['id'], $stay['customer_id'], ['booking_reference' => $stay['booking_number'], 'check_out' => $stay['check_out_date']]);
            }
        }

        if (service('moduleService')->isEnabled('events')) {
            $events = $db->table('events')->where('tenant_id', $tenantId)->where('deleted_at', null)->whereIn('status', ['published', 'registration_open', 'sold_out'])
                ->where('starts_at >=', $tomorrow . ' 00:00:00')->where('starts_at <=', $tomorrow . ' 23:59:59')->get()->getResultArray();
            foreach ($events as $event) {
                $attendees = $db->table('event_attendees')->select('customer_id')->distinct()->where('tenant_id', $tenantId)->where('event_id', $event['id'])
                    ->where('status', 'registered')->where('customer_id IS NOT NULL')->get()->getResultArray();
                foreach ($attendees as $a) {
                    $sent += self::once('event.reminder', 'event', $event['id'], $a['customer_id'], [
                        'event_name' => $event['name'], 'event_date' => substr($event['starts_at'], 0, 16), 'venue' => trim(($event['venue_name'] ?? '') . ' ' . ($event['city'] ?? '')),
                    ], $event['id'] . ':' . $a['customer_id']);
                }
            }
        }

        return $sent;
    }

    private static function once(string $eventKey, string $entityType, string $entityId, string $customerId, array $vars, ?string $dedupe = null): int
    {
        $customer = (new CustomerModel())->find($customerId);
        if ($customer === null) {
            return 0;
        }
        $already = db_connect()->table('notification_messages')->where('tenant_id', service('tenantContext')->requireTenantId())
            ->where('event_key', $eventKey)->where('entity_id', $entityId)->where('recipient_id', $customerId)->countAllResults();
        if ($already > 0) {
            return 0;
        }
        $customer = CustomerService::present($customer);
        NotificationService::make()->notify($eventKey, ['customer_name' => $customer['display_name'], ...$vars], ['customer' => $customer], $entityType, $entityId);

        return 1;
    }
}
