<?php

namespace Tests\Feature;

use App\Core\Mail\Mailer;
use App\Modules\Notifications\Services\NotificationService;
use App\Modules\Payments\Services\Payments;
use Tests\Support\Fixtures;
use Tests\Support\TestCase;
use Tests\Support\TestUpload;

/**
 * The three acceptance scenarios: the full conference (one customer, one
 * primary booking across every module), the individual guest stay, and a
 * venue-only organisation proving module independence.
 */
final class EndToEndScenarioTest extends TestCase
{
    use Fixtures;

    public function testLeadershipConferenceConnectsEveryModuleToOneBooking(): void
    {
        $t = $this->createTenant('Indawo Demo Lodge Conference Centre');
        $token = $t['token'];
        $branch = $this->mainBranchId($t);
        $this->financeSettings($t, ['deposit_policy' => 'percentage', 'deposit_value' => 50]);

        // Venue and equipment.
        $hall = $this->makeResource($t, 'daily', 15000, 1, ['name' => 'Main Hall']);
        $pa = $this->makeResource($t, 'daily', 800, 1, ['name' => 'PA System']);
        $projectors = $this->makeResource($t, 'quantity', 500, 4, ['name' => 'Projector']);
        // Rooms: 25 standard, 5 deluxe.
        $standard = $this->roomType($t, $branch, 'Standard Room', 'STD', 700, 25);
        $deluxe = $this->roomType($t, $branch, 'Deluxe Room', 'DLX', 1200, 5);
        $plan = $this->expect($this->api('post', 'accommodation/rate-plans', $token, ['name' => 'Bed & breakfast', 'code' => 'BB', 'meal_plan' => 'breakfast', 'refundable' => true, 'active' => true]), 201)['data'];
        $customer = $this->makeCustomer($t, 'ABC Leadership Institute', 'events@abc-leadership.test');

        // Operations template generated on confirmation.
        $team = $this->expect($this->api('post', 'operations/teams', $token, ['name' => 'Facilities']), 200)['data'];
        $this->expect($this->api('post', 'operations/templates', $token, ['name' => 'Conference setup', 'trigger' => 'booking_confirmed', 'tasks' => [
            ['title' => 'Hall setup', 'team_id' => $team['id'], 'offset_hours' => -24], ['title' => 'AV setup', 'offset_hours' => -12],
            ['title' => 'Room preparation', 'offset_hours' => -24], ['title' => 'Kitchen preparation', 'offset_hours' => -4], ['title' => 'Cleaning', 'offset_hours' => 60],
        ]]), 200);

        // ONE primary booking: hall, PA and two projectors for 20–22 November 2026.
        $booking = $this->expect($this->api('post', 'bookings', $token, [
            'customer_id' => $customer['id'], 'title' => 'Leadership Conference Package', 'attendee_count' => 100, 'items' => [
                ['resource_id' => $hall['id'], 'start' => '2026-11-20 08:00:00', 'end' => '2026-11-22 17:00:00'],
                ['resource_id' => $pa['id'], 'start' => '2026-11-20 08:00:00', 'end' => '2026-11-22 17:00:00'],
                ['resource_id' => $projectors['id'], 'start' => '2026-11-20 08:00:00', 'end' => '2026-11-22 17:00:00', 'quantity' => 2],
            ],
        ]), 201)['data'];
        $bookingId = $booking['id'];
        $this->expect($this->api('post', "bookings/{$bookingId}/submit", $token), 200);

        // Accommodation attached to the same booking: 60 guests, 2 nights.
        $stay = $this->expect($this->api('post', 'accommodation/stays', $token, [
            'booking_id' => $bookingId, 'branch_id' => $branch, 'customer_id' => $customer['id'], 'group_name' => 'ABC delegates',
            'check_in' => '2026-11-20', 'check_out' => '2026-11-22', 'adults' => 60, 'children' => 0, 'rooms' => [
                ['room_type_id' => $standard['id'], 'rate_plan_id' => $plan['id'], 'quantity' => 25, 'adults' => 50, 'children' => 0],
                ['room_type_id' => $deluxe['id'], 'rate_plan_id' => $plan['id'], 'quantity' => 5, 'adults' => 10, 'children' => 0],
            ],
        ]), 201)['data'];
        $this->assertSame($bookingId, $stay['booking_id']);

        // Catering on the same booking.
        $meal = fn (string $name, string $type, float $price) => $this->expect($this->api('post', 'catering/packages', $token, ['name' => $name, 'meal_type' => $type, 'pricing_type' => 'per_person', 'price' => $price]), 200)['data'];
        $catering = $this->expect($this->api('post', 'catering/orders', $token, ['booking_id' => $bookingId, 'title' => 'Leadership Conference catering', 'items' => [
            ['meal_package_id' => $meal('Breakfast', 'breakfast', 120)['id'], 'service_date' => '2026-11-21', 'service_time' => '07:30', 'quantity' => 60],
            ['meal_package_id' => $meal('Morning tea', 'morning_tea', 50)['id'], 'service_date' => '2026-11-20', 'service_time' => '10:30', 'quantity' => 100],
            ['meal_package_id' => $meal('Conference lunch', 'lunch', 180)['id'], 'service_date' => '2026-11-20', 'service_time' => '13:00', 'quantity' => 100],
            ['meal_package_id' => $meal('Gala dinner', 'dinner', 250)['id'], 'service_date' => '2026-11-20', 'service_time' => '18:30', 'quantity' => 60],
        ]]), 201)['data'];
        $this->expect($this->api('post', "catering/orders/{$catering['id']}/confirm", $token), 200);
        $this->assertEquals(7200 + 5000 + 18000 + 15000, (float) $catering['total']);

        // The event is separate from, but linked to, the booking.
        $event = $this->expect($this->api('post', 'events', $token, [
            'name' => 'Leadership Conference 2026', 'event_type' => 'conference', 'starts_at' => '2026-11-20 08:00', 'ends_at' => '2026-11-22 17:00',
            'booking_id' => $bookingId, 'venue_name' => 'Main Hall', 'city' => 'Maseru', 'capacity' => 150,
        ]), 201)['data'];
        $this->assertSame($customer['id'], $event['customer_id']);
        $ga = $this->expect($this->api('post', "events/{$event['id']}/ticket-types", $token, ['name' => 'General Admission', 'kind' => 'general', 'price' => 350, 'capacity' => 80]), 201)['data'];
        $vip = $this->expect($this->api('post', "events/{$event['id']}/ticket-types", $token, ['name' => 'VIP', 'kind' => 'vip', 'price' => 950, 'capacity' => 20]), 201)['data'];
        $this->expect($this->api('post', "events/{$event['id']}/open-registration", $token), 200);

        // Quotation built from everything on the booking.
        $bookingNow = $this->expect($this->api('get', "bookings/{$bookingId}", $token), 200)['data'];
        $quote = $this->expect($this->api('post', 'finance/quotations', $token, ['booking_id' => $bookingId]), 201)['data'];
        $this->assertEquals((float) $bookingNow['total'] + (float) $catering['total'], (float) $quote['total']);
        $types = array_count_values(array_column($quote['items'], 'item_type'));
        $this->assertSame(2, $types['accommodation']);
        $this->assertSame(4, $types['catering']);
        $this->assertSame(3, $types['resource']);
        $lunch = current(array_filter($quote['items'], static fn ($l) => $l['description'] === 'Conference lunch'));
        $this->assertEquals(18000.0, (float) $lunch['total']);

        $this->expect($this->api('post', "finance/quotations/{$quote['id']}/send", $token), 200);
        $accepted = $this->expect($this->api('post', "finance/quotations/{$quote['id']}/accept", $token), 200)['data'];
        $this->assertSame('awaiting_payment', $this->bookingStatus($t, $bookingId));
        $invoice = $this->expect($this->api('get', "finance/invoices/{$accepted['invoice_id']}", $token), 200)['data'];
        $this->assertSame($bookingId, $invoice['booking_id']);
        $this->assertEquals(round((float) $invoice['total'] / 2, 2), (float) $invoice['deposit_amount']);

        // 50% deposit confirms the booking and generates the operations tasks.
        $this->expect($this->api('post', 'payments', $token, ['invoice_id' => $invoice['id'], 'provider' => 'bank_transfer', 'amount' => $invoice['deposit_amount'], 'external_reference' => 'ABC-DEP']), 201);
        $this->assertSame('confirmed', $this->bookingStatus($t, $bookingId));
        $tasks = $this->expect($this->api('get', "operations/tasks?booking_id={$bookingId}", $token), 200)['data'];
        $this->assertEqualsCanonicalizing(['Hall setup', 'AV setup', 'Room preparation', 'Kitchen preparation', 'Cleaning'], array_column($tasks, 'title'));

        // Balance → paid, with a receipt for each payment.
        $balance = $this->expect($this->api('get', "finance/invoices/{$invoice['id']}", $token), 200)['data']['balance_due'];
        $this->expect($this->api('post', 'payments', $token, ['invoice_id' => $invoice['id'], 'provider' => 'bank_transfer', 'amount' => $balance, 'external_reference' => 'ABC-BAL']), 201);
        $this->assertSame('paid', $this->expect($this->api('get', "finance/invoices/{$invoice['id']}", $token), 200)['data']['status']);
        $this->assertCount(2, $this->expect($this->api('get', "payments/receipts?invoice_id={$invoice['id']}", $token), 200)['data']);

        // Kitchen sees the day's meals.
        $kitchen = $this->expect($this->api('get', 'catering/kitchen?date=2026-11-20', $token), 200)['data'];
        $this->assertSame(['morning_tea' => 100, 'lunch' => 100, 'dinner' => 60], $kitchen['totals']);

        // Ticketing: a VIP buys online, pays, and is scanned in.
        $order = $this->expect($this->api('post', "public/{$t['tenant']['slug']}/events/{$event['slug']}/orders", null, [
            'items' => [['ticket_type_id' => $vip['id'], 'quantity' => 1]], 'buyer' => ['name' => 'Palesa VIP', 'email' => 'palesa@example.test'],
        ]), 201)['data'];
        $ticketOrder = $this->expect($this->api('get', 'ticket-orders', $token), 200)['data'][0];
        $ticketInvoice = $this->expect($this->api('get', "ticket-orders/{$ticketOrder['id']}", $token), 200)['data']['invoice_id'];
        $this->expect($this->api('post', 'payments', $token, ['invoice_id' => $ticketInvoice, 'provider' => 'cash', 'amount' => 950]), 201);
        $ticket = $this->expect($this->api('get', "tickets?order_id={$ticketOrder['id']}", $token), 200)['data'][0];
        $qr = $this->expect($this->api('get', "tickets/{$ticket['id']}", $token), 200)['data']['qr_payload'];
        $this->assertSame('valid', $this->expect($this->api('post', "events/{$event['id']}/scan", $token, ['code' => $qr]), 200)['data']['result']);
        $this->assertNotEmpty($order['portal_url']);
        $this->assertNotNull($ga);

        // Housekeeping: rooms ready before arrival, dirty after checkout.
        $roomIds = array_column($this->expect($this->api('get', 'accommodation/rooms?per_page=100', $token), 200)['data'], 'id', 'room_number');
        $stayDetail = $this->expect($this->api('get', "accommodation/stays/{$stay['id']}", $token), 200)['data'];
        foreach ($stayDetail['rooms'] as $requirement) {
            $prefix = $requirement['room_type_id'] === $standard['id'] ? 'S' : 'D';
            for ($i = 1; $i <= (int) $requirement['quantity']; $i++) {
                $r = $this->api('post', "accommodation/stays/{$stay['id']}/allocate", $token, ['stay_room_id' => $requirement['id'], 'room_id' => $roomIds[$prefix . $i]]);
                $this->assertSame(200, $r->response()->getStatusCode(), (string) $r->response()->getBody());
            }
        }
        $this->expect($this->api('post', "accommodation/stays/{$stay['id']}/check-in", $token), 200);
        $this->expect($this->api('post', "accommodation/stays/{$stay['id']}/check-out", $token), 200);
        $dirty = array_filter($this->expect($this->api('get', 'housekeeping/rooms?per_page=100', $token), 200)['data'], static fn ($r) => $r['housekeeping']['status'] === 'dirty');
        $this->assertCount(30, $dirty);
        $this->assertCount(30, $this->expect($this->api('get', 'housekeeping/tasks?per_page=100', $token), 200)['data']);

        // ONE customer: every record points back to the same customer and booking.
        $this->assertSame(1, db_connect()->table('customers')->where('organisation_name', 'ABC Leadership Institute')->countAllResults());
        foreach (['accommodation_stays', 'catering_orders', 'events', 'quotations', 'invoices'] as $table) {
            $this->assertSame($bookingId, db_connect()->table($table)->where('booking_id', $bookingId)->get()->getRowArray()['booking_id'], $table);
        }
        $this->assertSame(1, db_connect()->table('bookings')->where('customer_id', $customer['id'])->countAllResults());
    }

    public function testIndividualGuestBooksPaysStaysAndHandsRoomToHousekeeping(): void
    {
        Mailer::reset();
        $t = $this->createTenant('Mountain Guesthouse');
        $token = $t['token'];
        $slug = $t['tenant']['slug'];
        $branch = $this->mainBranchId($t);
        $this->expect($this->api('put', 'booking-settings', $token, ['public_policy' => 'instant_confirmation', 'default_hold_minutes' => 60]), 200);
        $this->financeSettings($t, ['deposit_policy' => 'full']);
        $deluxe = $this->roomType($t, $branch, 'Deluxe Room', 'DLX', 1200, 1);
        $plan = $this->expect($this->api('post', 'accommodation/rate-plans', $token, ['name' => 'Room only', 'code' => 'RO', 'meal_plan' => 'room_only', 'refundable' => true, 'active' => true]), 201)['data'];
        $breakfast = $this->expect($this->api('post', 'accommodation/extras', $token, ['name' => 'Breakfast', 'pricing_type' => 'per_person_per_night', 'price' => 120, 'active' => true]), 201)['data'];

        // Search and book publicly: 20–23 November, 1 Deluxe Room, 2 adults, breakfast.
        $search = $this->expect($this->api('get', "public/{$slug}/stays/search?check_in=2026-11-20&check_out=2026-11-23&adults=2&children=0&rooms=1"), 200)['data'];
        $this->assertSame('Deluxe Room', $search['items'][0]['room_type']['name']);
        $booked = $this->expect($this->api('post', "public/{$slug}/stays/book", null, [
            'branch_id' => $branch, 'check_in' => '2026-11-20', 'check_out' => '2026-11-23', 'adults' => 2, 'children' => 0,
            'rooms' => [['room_type_id' => $deluxe['id'], 'rate_plan_id' => $plan['id'], 'quantity' => 1, 'adults' => 2, 'children' => 0]],
            'extras' => [['extra_id' => $breakfast['id'], 'quantity' => 1, 'persons' => 2]],
            'customer' => ['name' => 'Thabo Guest', 'email' => 'thabo@example.test', 'phone' => '+266 5800 1111'],
        ]), 201)['data'];
        $this->assertSame('confirmed', $booked['status']);
        $this->assertEquals(3 * 1200 + 3 * 2 * 120, (float) $booked['total']);

        // Confirmation email queued; an invoice exists automatically (feature on) incl. breakfast.
        $this->assertContains('booking.received', array_column(db_connect()->table('notification_messages')->get()->getResultArray(), 'event_key'));
        $invoice = $this->expect($this->api('get', 'finance/invoices', $token), 200)['data'][0];
        $detail = $this->expect($this->api('get', "finance/invoices/{$invoice['id']}", $token), 200)['data'];
        $this->assertContains('Breakfast', array_column($detail['items'], 'description'));
        $this->assertEquals((float) $booked['total'], (float) $detail['total']);

        // Guest pays by EFT through the portal and uploads proof; staff approve → receipt.
        parse_str((string) parse_url($booked['portal_url'], PHP_URL_QUERY), $q);
        $session = $this->expect($this->api('post', "public/{$slug}/portal/session", null, ['token' => $q['token']]), 200)['data']['access_token'];
        $started = $this->expect($this->api('post', "portal/invoices/{$invoice['id']}/pay", $session, ['provider' => 'bank_transfer']), 201)['data'];
        $paymentId = $started['payment']['id'];
        service('tenantContext')->runAs($t['tenant'], static fn () => Payments::service()->uploadProof($paymentId, TestUpload::pdf(), $started['payment']['invoice']['id'] ? db_connect()->table('payments')->where('id', $paymentId)->get()->getRowArray()['customer_id'] : null));
        $this->expect($this->api('post', "payments/{$paymentId}/approve", $token), 200);
        $receipts = $this->expect($this->api('get', 'portal/payments', $session), 200)['data'];
        $this->assertNotNull($receipts[0]['receipt']);
        $this->api('get', "portal/receipts/{$receipts[0]['receipt']['id']}/pdf", $session)->assertStatus(200);

        // Check in, stay, check out; housekeeping receives the room.
        $stay = $this->expect($this->api('get', 'accommodation/stays', $token), 200)['data'][0];
        $stayDetail = $this->expect($this->api('get', "accommodation/stays/{$stay['id']}", $token), 200)['data'];
        $room = $this->expect($this->api('get', 'accommodation/rooms', $token), 200)['data'][0];
        $this->expect($this->api('post', "accommodation/stays/{$stay['id']}/allocate", $token, ['stay_room_id' => $stayDetail['rooms'][0]['id'], 'room_id' => $room['id']]), 200);
        $this->expect($this->api('post', "accommodation/stays/{$stay['id']}/check-in", $token), 200);
        $this->expect($this->api('post', "accommodation/stays/{$stay['id']}/check-out", $token), 200);
        $this->assertSame('dirty', $this->expect($this->api('get', 'housekeeping/rooms', $token), 200)['data'][0]['housekeeping']['status']);
        $this->assertSame('checkout_clean', $this->expect($this->api('get', 'housekeeping/tasks', $token), 200)['data'][0]['task_type']);

        $counts = NotificationService::flushQueue();
        $this->assertGreaterThanOrEqual(2, $counts['sent']);
    }

    public function testVenueOnlyOrganisationWorksWithoutOtherModules(): void
    {
        $platform = $this->platformToken();
        $this->expect($this->api('post', 'platform/plans', $platform, [
            'code' => 'venue', 'name' => 'Venue', 'price_monthly' => 19, 'modules' => ['customers', 'resources', 'bookings', 'finance'],
        ]), 201);
        $t = $this->createTenant('City Hall Venues', 'venue');
        $token = $t['token'];

        $nav = array_column($this->json($this->api('get', 'auth/me', $token))['data']['navigation'], 'key');
        $this->assertContains('bookings', $nav);
        $this->assertContains('finance', $nav);
        foreach (['accommodation', 'events', 'catering', 'tasks', 'payments', 'housekeeping'] as $absent) {
            $this->assertNotContains($absent, $nav);
        }
        foreach (['accommodation/room-types', 'events', 'catering/orders', 'operations/tasks', 'payments', 'housekeeping/rooms', 'documents'] as $route) {
            $this->assertApiError($this->api('get', $route, $token), 403, 'MODULE_DISABLED');
        }

        $hall = $this->makeResource($t, 'hourly', 400);
        $customer = $this->makeCustomer($t, 'Rotary Club');
        $booking = $this->makeBooking($t, $customer['id'], $hall['id'], 1, 12);
        $this->expect($this->api('post', "bookings/{$booking['id']}/confirm", $token), 200);
        $invoice = $this->expect($this->api('post', "finance/invoices/from-booking/{$booking['id']}", $token), 200)['data'];
        $this->assertEquals((float) $booking['total'], (float) $invoice['total']);
        $this->assertSame(['resource'], array_values(array_unique(array_column($invoice['items'], 'item_type'))));
        $this->expect($this->api('get', 'dashboard', $token), 200);
        $this->expect($this->api('get', "public/{$t['tenant']['slug']}/booking-options"), 200);
    }

    private function roomType(array $t, string $branch, string $name, string $code, float $rate, int $rooms): array
    {
        $type = $this->expect($this->api('post', 'accommodation/room-types', $t['token'], [
            'branch_id' => $branch, 'name' => $name, 'code' => $code, 'maximum_adults' => 2, 'maximum_children' => 0, 'maximum_occupancy' => 2,
            'base_rate' => $rate, 'currency' => 'LSL', 'minimum_stay_nights' => 1, 'publicly_bookable' => true,
        ]), 201)['data'];
        for ($i = 1; $i <= $rooms; $i++) {
            $this->expect($this->api('post', 'accommodation/rooms', $t['token'], ['branch_id' => $branch, 'room_type_id' => $type['id'], 'room_number' => $code[0] . $i]), 201);
        }

        return $type;
    }

    private function bookingStatus(array $t, string $id): string
    {
        return $this->expect($this->api('get', "bookings/{$id}", $t['token']), 200)['data']['status'];
    }
}
