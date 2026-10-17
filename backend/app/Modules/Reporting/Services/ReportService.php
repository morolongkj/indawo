<?php

namespace App\Modules\Reporting\Services;

use App\Core\Exceptions\ForbiddenException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Exceptions\ValidationException;
use App\Core\Support\Money;
use App\Core\Tenancy\TenantContext;
use CodeIgniter\Database\BaseBuilder;

/**
 * Module-aware operational reports. Each report declares the modules it
 * needs; reports for disabled modules are neither listed nor runnable.
 *
 * Every report returns the same shape so exports stay readable:
 *   { key, title, period:{from,to}, currency, summary:[{label,value,format}], tables:[{title, columns:[{key,label,format}], rows}] }
 *
 * Queries are written against tables directly for aggregation, so each one
 * applies tenant_id and the caller's branch restriction via scope().
 */
final class ReportService
{
    private const REPORTS = [
        'bookings' => ['title' => 'Bookings', 'modules' => ['bookings'], 'permission' => 'booking.view'],
        'accommodation' => ['title' => 'Accommodation performance', 'modules' => ['accommodation'], 'permission' => 'accommodation.view'],
        'finance' => ['title' => 'Finance', 'modules' => ['finance'], 'permission' => 'finance.view'],
        'events' => ['title' => 'Events', 'modules' => ['events'], 'permission' => 'event.view'],
        'ticketing' => ['title' => 'Ticket sales', 'modules' => ['ticketing'], 'permission' => 'ticket.view'],
        'catering' => ['title' => 'Catering', 'modules' => ['catering'], 'permission' => 'catering.view'],
        'housekeeping' => ['title' => 'Housekeeping', 'modules' => ['housekeeping'], 'permission' => 'housekeeping.view'],
    ];

    private string $from;
    private string $to;
    private ?string $branchId = null;

    public function __construct(private readonly TenantContext $context)
    {
    }

    public static function make(): self
    {
        return new self(service('tenantContext'));
    }

    /** Reports available to the current user under the tenant's enabled modules. */
    public function available(): array
    {
        $out = [];
        foreach (self::REPORTS as $key => $report) {
            if ($this->allowed($report)) {
                $out[] = ['key' => $key, 'title' => $report['title']];
            }
        }

        return $out;
    }

    public function run(string $key, array $filters): array
    {
        $report = self::REPORTS[$key] ?? throw new NotFoundException('Report not found.');
        foreach ($report['modules'] as $module) {
            service('moduleService')->requireEnabled($this->context->tenantId(), $module);
        }
        if (! service('permissionService')->has($report['permission'])) {
            throw new ForbiddenException('You do not have access to this report.', [], 'PERMISSION_DENIED');
        }
        $this->from = $filters['from'] ?? date('Y-m-01');
        $this->to = $filters['to'] ?? date('Y-m-t');
        if ($this->to < $this->from || (strtotime($this->to) - strtotime($this->from)) > 366 * 86400) {
            throw new ValidationException('Choose a period of up to one year.', ['to' => 'Invalid period.']);
        }
        $this->branchId = $filters['branch_id'] ?? null;
        if ($this->branchId !== null && ! $this->context->canAccessBranch($this->branchId)) {
            throw new ForbiddenException('You cannot report on that branch.');
        }

        return [
            'key' => $key, 'title' => $report['title'], 'period' => ['from' => $this->from, 'to' => $this->to],
            'branch_id' => $this->branchId, 'currency' => $this->context->tenant()['currency'] ?? 'LSL',
            ...$this->{$key}($filters),
        ];
    }

    // ---- Reports -------------------------------------------------------

    private function bookings(array $filters): array
    {
        $base = fn (): BaseBuilder => $this->bookingQuery($filters);
        $all = $base()->select('status, source, total')->get()->getResultArray();
        $live = array_filter($all, static fn ($b) => ! in_array($b['status'], ['draft', 'cancelled', 'no_show'], true));
        $cancelled = array_filter($all, static fn ($b) => $b['status'] === 'cancelled');
        $value = array_sum(array_map(static fn ($b) => Money::cents($b['total']), $live));

        $bySource = [];
        foreach ($all as $b) {
            $row = &$bySource[$b['source']];
            $row ??= ['source' => $b['source'], 'bookings' => 0, 'cancelled' => 0, 'value' => 0];
            $row['bookings']++;
            $row['cancelled'] += $b['status'] === 'cancelled' ? 1 : 0;
            $row['value'] += $b['status'] === 'cancelled' || $b['status'] === 'draft' ? 0 : Money::cents($b['total']);
            unset($row);
        }
        $byDay = $base()->select('DATE(starts_at) AS day, COUNT(*) AS bookings, SUM(total) AS value')
            ->whereNotIn('bookings.status', ['draft', 'cancelled', 'no_show'])->groupBy('DATE(starts_at)')->orderBy('day')->get()->getResultArray();

        // Utilisation: booked hours/nights per resource against the period.
        $util = $this->scope(db_connect()->table('booking_items'), 'booking_items')
            ->select('booking_items.resource_id, resources.name, resources.booking_mode, SUM(booking_items.quantity) AS units, COUNT(DISTINCT booking_items.booking_id) AS bookings, SUM(booking_items.total) AS revenue')
            ->join('bookings', 'bookings.id = booking_items.booking_id')
            ->join('resources', 'resources.id = booking_items.resource_id')
            ->whereNotIn('bookings.status', ['draft', 'cancelled', 'no_show'])->where('bookings.deleted_at', null)
            ->where('booking_items.start_datetime <=', $this->to . ' 23:59:59')->where('booking_items.end_datetime >=', $this->from . ' 00:00:00');
        if (! empty($filters['resource_id'])) {
            $util->where('booking_items.resource_id', $filters['resource_id']);
        }
        $utilRows = $util->groupBy(['booking_items.resource_id', 'resources.name', 'resources.booking_mode'])->orderBy('revenue', 'desc')->get()->getResultArray();
        $periodHours = (strtotime($this->to . ' 23:59:59') - strtotime($this->from . ' 00:00:00') + 1) / 3600;
        foreach ($utilRows as &$row) {
            $hours = $this->bookedHours($row['resource_id']);
            $row['booked_hours'] = round($hours, 1);
            $row['utilisation'] = $periodHours > 0 ? round(min(100, $hours / $periodHours * 100), 1) : 0;
            $row['revenue'] = Money::round($row['revenue']);
        }
        unset($row);

        return [
            'summary' => [
                ['label' => 'Bookings', 'value' => count($live), 'format' => 'number'],
                ['label' => 'Booking value', 'value' => Money::amount($value), 'format' => 'money'],
                ['label' => 'Average booking value', 'value' => $live === [] ? 0 : Money::amount(intdiv($value, count($live))), 'format' => 'money'],
                ['label' => 'Cancellations', 'value' => count($cancelled), 'format' => 'number'],
                ['label' => 'Cancellation rate', 'value' => $all === [] ? 0 : round(count($cancelled) / count($all) * 100, 1), 'format' => 'percent'],
            ],
            'tables' => [
                ['title' => 'By source', 'columns' => [['key' => 'source', 'label' => 'Source'], ['key' => 'bookings', 'label' => 'Bookings', 'format' => 'number'], ['key' => 'cancelled', 'label' => 'Cancelled', 'format' => 'number'], ['key' => 'value', 'label' => 'Value', 'format' => 'money']],
                    'rows' => array_values(array_map(static fn ($r) => [...$r, 'value' => Money::amount($r['value'])], $bySource))],
                ['title' => 'Daily volume', 'columns' => [['key' => 'day', 'label' => 'Date'], ['key' => 'bookings', 'label' => 'Bookings', 'format' => 'number'], ['key' => 'value', 'label' => 'Value', 'format' => 'money']],
                    'rows' => array_map(static fn ($r) => [...$r, 'bookings' => (int) $r['bookings'], 'value' => Money::round($r['value'])], $byDay)],
                ['title' => 'Resource utilisation', 'columns' => [['key' => 'name', 'label' => 'Resource'], ['key' => 'bookings', 'label' => 'Bookings', 'format' => 'number'], ['key' => 'booked_hours', 'label' => 'Booked hours', 'format' => 'number'], ['key' => 'utilisation', 'label' => 'Utilisation', 'format' => 'percent'], ['key' => 'revenue', 'label' => 'Revenue', 'format' => 'money']],
                    'rows' => array_map(static fn ($r) => array_diff_key($r, ['resource_id' => 1, 'booking_mode' => 1, 'units' => 1]), $utilRows)],
            ],
        ];
    }

    /**
     * Standard hospitality metrics for the period:
     *   occupancy = occupied room nights / available room nights
     *   ADR       = room revenue / occupied room nights
     *   RevPAR    = room revenue / available room nights
     * Room revenue is recognised per night (stay room total pro-rated over its nights).
     */
    private function accommodation(array $filters): array
    {
        $nights = (int) ((strtotime($this->to) - strtotime($this->from)) / 86400) + 1;
        $rooms = $this->scope(db_connect()->table('accommodation_rooms'), 'accommodation_rooms')->where('deleted_at', null)
            ->whereNotIn('status', ['out_of_service'])->countAllResults();
        $available = $rooms * $nights;
        $periodEnd = date('Y-m-d', strtotime($this->to . ' +1 day'));

        $stayRooms = $this->scope(db_connect()->table('accommodation_stay_rooms'), 'accommodation_stays')
            ->select('accommodation_stay_rooms.quantity, accommodation_stay_rooms.room_total, accommodation_stay_rooms.room_type_id, accommodation_stays.check_in_date, accommodation_stays.check_out_date, accommodation_stays.number_of_nights')
            ->join('accommodation_stays', 'accommodation_stays.id = accommodation_stay_rooms.stay_id')
            ->whereNotIn('accommodation_stays.status', ['cancelled', 'no_show'])
            ->where('accommodation_stays.check_in_date <', $periodEnd)->where('accommodation_stays.check_out_date >', $this->from)
            ->get()->getResultArray();
        $types = array_column($this->scope(db_connect()->table('accommodation_room_types'), 'accommodation_room_types')->select('id, name')->get()->getResultArray(), 'name', 'id');

        $occupied = 0;
        $revenueCents = 0;
        $byType = [];
        foreach ($stayRooms as $r) {
            $overlap = max(0, (int) ((strtotime(min($r['check_out_date'], $periodEnd)) - strtotime(max($r['check_in_date'], $this->from))) / 86400));
            $roomNights = $overlap * (int) $r['quantity'];
            $stayNights = max(1, (int) $r['number_of_nights']);
            $revenue = (int) round(Money::cents($r['room_total']) * $overlap / $stayNights);
            $occupied += $roomNights;
            $revenueCents += $revenue;
            $t = &$byType[$r['room_type_id']];
            $t ??= ['room_type' => $types[$r['room_type_id']] ?? 'Room', 'room_nights' => 0, 'revenue' => 0];
            $t['room_nights'] += $roomNights;
            $t['revenue'] += $revenue;
            unset($t);
        }
        $arrivals = $this->scope(db_connect()->table('accommodation_stays'), 'accommodation_stays')->select('AVG(number_of_nights) AS alos, COUNT(*) AS stays')
            ->whereNotIn('status', ['cancelled', 'no_show'])->where('check_in_date >=', $this->from)->where('check_in_date <=', $this->to)->get()->getRowArray();

        return [
            'summary' => [
                ['label' => 'Occupancy', 'value' => $available > 0 ? round($occupied / $available * 100, 1) : 0, 'format' => 'percent'],
                ['label' => 'Available room nights', 'value' => $available, 'format' => 'number'],
                ['label' => 'Occupied room nights', 'value' => $occupied, 'format' => 'number'],
                ['label' => 'Room revenue', 'value' => Money::amount($revenueCents), 'format' => 'money'],
                ['label' => 'ADR', 'value' => $occupied > 0 ? Money::amount(intdiv($revenueCents, $occupied)) : 0, 'format' => 'money'],
                ['label' => 'RevPAR', 'value' => $available > 0 ? Money::amount(intdiv($revenueCents, $available)) : 0, 'format' => 'money'],
                ['label' => 'Average length of stay (nights)', 'value' => round((float) ($arrivals['alos'] ?? 0), 2), 'format' => 'number'],
                ['label' => 'Arrivals', 'value' => (int) ($arrivals['stays'] ?? 0), 'format' => 'number'],
            ],
            'tables' => [[
                'title' => 'By room type',
                'columns' => [['key' => 'room_type', 'label' => 'Room type'], ['key' => 'room_nights', 'label' => 'Room nights', 'format' => 'number'], ['key' => 'revenue', 'label' => 'Revenue', 'format' => 'money'], ['key' => 'adr', 'label' => 'ADR', 'format' => 'money']],
                'rows' => array_values(array_map(static fn ($t) => [...$t, 'revenue' => Money::amount($t['revenue']), 'adr' => $t['room_nights'] > 0 ? Money::amount(intdiv($t['revenue'], $t['room_nights'])) : 0], $byType)),
            ]],
        ];
    }

    /** Revenue = issued invoices in the period net of credit notes; cancelled invoices never count. */
    private function finance(array $filters): array
    {
        $invoices = $this->scope(db_connect()->table('invoices'), 'invoices')->where('deleted_at', null)
            ->whereNotIn('status', ['draft', 'cancelled'])->where('issue_date >=', $this->from)->where('issue_date <=', $this->to)
            ->select('total, amount_credited, source_type')->get()->getResultArray();
        $revenue = array_sum(array_map(static fn ($i) => Money::cents($i['total']) - Money::cents($i['amount_credited']), $invoices));
        $bySourceRows = [];
        foreach ($invoices as $i) {
            $key = $i['source_type'] ?? 'manual';
            $bySourceRows[$key] = ($bySourceRows[$key] ?? 0) + Money::cents($i['total']) - Money::cents($i['amount_credited']);
        }

        $receivable = $this->scope(db_connect()->table('invoices'), 'invoices')->where('deleted_at', null)->whereIn('status', ['issued', 'partially_paid', 'overdue'])
            ->select('balance_due, deposit_amount, amount_paid, amount_refunded, status')->get()->getResultArray();
        $outstanding = array_sum(array_map(static fn ($i) => Money::cents($i['balance_due']), $receivable));
        $overdue = array_sum(array_map(static fn ($i) => $i['status'] === 'overdue' ? Money::cents($i['balance_due']) : 0, $receivable));
        $depositsDue = array_sum(array_map(static fn ($i) => max(0, Money::cents($i['deposit_amount']) - (Money::cents($i['amount_paid']) - Money::cents($i['amount_refunded']))), $receivable));

        $out = [
            'summary' => [
                ['label' => 'Revenue invoiced', 'value' => Money::amount($revenue), 'format' => 'money'],
                ['label' => 'Outstanding balances', 'value' => Money::amount($outstanding), 'format' => 'money'],
                ['label' => 'Overdue', 'value' => Money::amount($overdue), 'format' => 'money'],
                ['label' => 'Deposits outstanding', 'value' => Money::amount($depositsDue), 'format' => 'money'],
            ],
            'tables' => [[
                'title' => 'Revenue by source', 'columns' => [['key' => 'source', 'label' => 'Source'], ['key' => 'revenue', 'label' => 'Revenue', 'format' => 'money']],
                'rows' => array_map(static fn ($k, $v) => ['source' => str_replace('_', ' ', $k), 'revenue' => Money::amount($v)], array_keys($bySourceRows), $bySourceRows),
            ]],
        ];

        if (service('moduleService')->isEnabled('payments')) {
            $payments = $this->scope(db_connect()->table('payments'), 'payments')->select('provider, COUNT(*) AS payments, SUM(amount) AS amount')
                ->whereIn('status', ['completed', 'partially_refunded', 'refunded'])->where('received_at >=', $this->from . ' 00:00:00')->where('received_at <=', $this->to . ' 23:59:59')
                ->groupBy('provider')->get()->getResultArray();
            $refunds = $this->scope(db_connect()->table('refunds'), 'refunds')->select('COUNT(*) AS refunds, SUM(amount) AS amount')->where('status', 'completed')
                ->where('processed_at >=', $this->from . ' 00:00:00')->where('processed_at <=', $this->to . ' 23:59:59')->get()->getRowArray();
            $received = array_sum(array_map(static fn ($p) => Money::cents($p['amount']), $payments));
            $out['summary'][] = ['label' => 'Payments received', 'value' => Money::amount($received), 'format' => 'money'];
            $out['summary'][] = ['label' => 'Refunds', 'value' => Money::round($refunds['amount'] ?? 0), 'format' => 'money'];
            $out['summary'][] = ['label' => 'Net cash received', 'value' => Money::amount($received - Money::cents($refunds['amount'] ?? 0)), 'format' => 'money'];
            $out['tables'][] = [
                'title' => 'Payments by method', 'columns' => [['key' => 'provider', 'label' => 'Method'], ['key' => 'payments', 'label' => 'Payments', 'format' => 'number'], ['key' => 'amount', 'label' => 'Amount', 'format' => 'money']],
                'rows' => array_map(static fn ($p) => ['provider' => str_replace('_', ' ', $p['provider']), 'payments' => (int) $p['payments'], 'amount' => Money::round($p['amount'])], $payments),
            ];
        }

        return $out;
    }

    private function events(array $filters): array
    {
        $events = $this->scope(db_connect()->table('events'), 'events')->where('deleted_at', null)
            ->where('starts_at <=', $this->to . ' 23:59:59')->where('ends_at >=', $this->from . ' 00:00:00')->whereNotIn('status', ['draft', 'cancelled'])
            ->select('id, name, status, starts_at, capacity')->orderBy('starts_at')->get()->getResultArray();
        $ids = array_column($events, 'id') ?: [''];
        $attendance = [];
        foreach (db_connect()->table('event_attendees')->select('event_id, status, COUNT(*) AS n')->where('tenant_id', $this->context->requireTenantId())->whereIn('event_id', $ids)->groupBy(['event_id', 'status'])->get()->getResultArray() as $row) {
            $attendance[$row['event_id']][$row['status']] = (int) $row['n'];
        }
        $revenue = [];
        if (service('moduleService')->isEnabled('ticketing')) {
            foreach (db_connect()->table('ticket_orders')->select('event_id, SUM(total) AS revenue, SUM(quantity) AS tickets')->where('tenant_id', $this->context->requireTenantId())
                ->whereIn('event_id', $ids)->where('status', 'paid')->groupBy('event_id')->get()->getResultArray() as $row) {
                $revenue[$row['event_id']] = $row;
            }
        }
        $rows = array_map(static function (array $e) use ($attendance, $revenue): array {
            $registered = ($attendance[$e['id']]['registered'] ?? 0) + ($attendance[$e['id']]['checked_in'] ?? 0);
            $checked = $attendance[$e['id']]['checked_in'] ?? 0;

            return [
                'name' => $e['name'], 'date' => substr($e['starts_at'], 0, 10), 'status' => $e['status'], 'registered' => $registered, 'attended' => $checked,
                'attendance' => $registered > 0 ? round($checked / $registered * 100, 1) : 0, 'tickets' => (int) ($revenue[$e['id']]['tickets'] ?? 0),
                'revenue' => Money::round($revenue[$e['id']]['revenue'] ?? 0),
            ];
        }, $events);

        return [
            'summary' => [
                ['label' => 'Events', 'value' => count($rows), 'format' => 'number'],
                ['label' => 'Events held', 'value' => count(array_filter($events, static fn ($e) => in_array($e['status'], ['in_progress', 'completed'], true))), 'format' => 'number'],
                ['label' => 'Registered attendees', 'value' => array_sum(array_column($rows, 'registered')), 'format' => 'number'],
                ['label' => 'Attended', 'value' => array_sum(array_column($rows, 'attended')), 'format' => 'number'],
                ['label' => 'Tickets sold', 'value' => array_sum(array_column($rows, 'tickets')), 'format' => 'number'],
                ['label' => 'Event revenue', 'value' => Money::round(array_sum(array_column($rows, 'revenue'))), 'format' => 'money'],
            ],
            'tables' => [[
                'title' => 'Events', 'columns' => [['key' => 'name', 'label' => 'Event'], ['key' => 'date', 'label' => 'Date'], ['key' => 'status', 'label' => 'Status'], ['key' => 'registered', 'label' => 'Registered', 'format' => 'number'], ['key' => 'attended', 'label' => 'Attended', 'format' => 'number'], ['key' => 'attendance', 'label' => 'Attendance', 'format' => 'percent'], ['key' => 'tickets', 'label' => 'Tickets', 'format' => 'number'], ['key' => 'revenue', 'label' => 'Revenue', 'format' => 'money']],
                'rows' => $rows,
            ]],
        ];
    }

    private function ticketing(array $filters): array
    {
        $tenant = $this->context->requireTenantId();
        $orders = $this->scope(db_connect()->table('ticket_orders'), 'ticket_orders')->where('status', 'paid')
            ->where('paid_at >=', $this->from . ' 00:00:00')->where('paid_at <=', $this->to . ' 23:59:59')->select('id, total')->get()->getResultArray();
        $orderIds = array_column($orders, 'id') ?: [''];
        $types = db_connect()->table('tickets')->select('ticket_types.name, ticket_types.kind, COUNT(*) AS sold, SUM(CASE WHEN tickets.status = \'checked_in\' THEN 1 ELSE 0 END) AS checked_in, SUM(tickets.price) AS revenue')
            ->join('ticket_types', 'ticket_types.id = tickets.ticket_type_id')->where('tickets.tenant_id', $tenant)->whereIn('tickets.order_id', $orderIds)
            ->whereIn('tickets.status', ['issued', 'checked_in'])->groupBy(['ticket_types.name', 'ticket_types.kind'])->orderBy('sold', 'desc')->get()->getResultArray();
        $sold = array_sum(array_map('intval', array_column($types, 'sold')));
        $checked = array_sum(array_map('intval', array_column($types, 'checked_in')));

        return [
            'summary' => [
                ['label' => 'Tickets sold', 'value' => $sold, 'format' => 'number'],
                ['label' => 'Checked in', 'value' => $checked, 'format' => 'number'],
                ['label' => 'Attendance', 'value' => $sold > 0 ? round($checked / $sold * 100, 1) : 0, 'format' => 'percent'],
                ['label' => 'Ticket revenue', 'value' => Money::round(array_sum(array_column($orders, 'total'))), 'format' => 'money'],
                ['label' => 'Orders', 'value' => count($orders), 'format' => 'number'],
            ],
            'tables' => [[
                'title' => 'Ticket type distribution', 'columns' => [['key' => 'name', 'label' => 'Ticket type'], ['key' => 'kind', 'label' => 'Kind'], ['key' => 'sold', 'label' => 'Sold', 'format' => 'number'], ['key' => 'checked_in', 'label' => 'Checked in', 'format' => 'number'], ['key' => 'share', 'label' => 'Share', 'format' => 'percent'], ['key' => 'revenue', 'label' => 'Revenue', 'format' => 'money']],
                'rows' => array_map(static fn ($t) => [...$t, 'sold' => (int) $t['sold'], 'checked_in' => (int) $t['checked_in'], 'share' => $sold > 0 ? round($t['sold'] / $sold * 100, 1) : 0, 'revenue' => Money::round($t['revenue'])], $types),
            ]],
        ];
    }

    private function catering(array $filters): array
    {
        $items = $this->scope(db_connect()->table('catering_order_items'), 'catering_order_items')
            ->select('catering_order_items.meal_type, catering_order_items.status, catering_order_items.quantity, catering_order_items.total, catering_order_items.order_id')
            ->join('catering_orders', 'catering_orders.id = catering_order_items.order_id')
            ->whereIn('catering_orders.status', ['confirmed', 'in_preparation', 'completed'])->where('catering_orders.deleted_at', null)
            ->where('catering_order_items.service_date >=', $this->from)->where('catering_order_items.service_date <=', $this->to)
            ->where('catering_order_items.status !=', 'cancelled')->get()->getResultArray();
        $byMeal = [];
        foreach ($items as $i) {
            $m = &$byMeal[$i['meal_type']];
            $m ??= ['meal_type' => str_replace('_', ' ', $i['meal_type']), 'quantity' => 0, 'served' => 0, 'revenue' => 0];
            $m['quantity'] += (int) $i['quantity'];
            $m['served'] += $i['status'] === 'served' ? (int) $i['quantity'] : 0;
            $m['revenue'] += Money::cents($i['total']);
            unset($m);
        }

        return [
            'summary' => [
                ['label' => 'Catering orders', 'value' => count(array_unique(array_column($items, 'order_id'))), 'format' => 'number'],
                ['label' => 'Meals planned', 'value' => array_sum(array_column($byMeal, 'quantity')), 'format' => 'number'],
                ['label' => 'Meals served', 'value' => array_sum(array_column($byMeal, 'served')), 'format' => 'number'],
                ['label' => 'Catering revenue', 'value' => Money::amount(array_sum(array_column($byMeal, 'revenue'))), 'format' => 'money'],
            ],
            'tables' => [[
                'title' => 'By meal type', 'columns' => [['key' => 'meal_type', 'label' => 'Meal'], ['key' => 'quantity', 'label' => 'Planned', 'format' => 'number'], ['key' => 'served', 'label' => 'Served', 'format' => 'number'], ['key' => 'revenue', 'label' => 'Revenue', 'format' => 'money']],
                'rows' => array_values(array_map(static fn ($m) => [...$m, 'revenue' => Money::amount($m['revenue'])], $byMeal)),
            ]],
        ];
    }

    private function housekeeping(array $filters): array
    {
        $tasks = $this->scope(db_connect()->table('housekeeping_tasks'), 'housekeeping_tasks')
            ->select('task_type, status, created_at, started_at, completed_at')
            ->where('completed_at >=', $this->from . ' 00:00:00')->where('completed_at <=', $this->to . ' 23:59:59')
            ->whereIn('status', ['completed', 'inspected'])->get()->getResultArray();
        $turnarounds = array_values(array_filter(array_map(static fn ($t) => $t['started_at'] ? (strtotime($t['completed_at']) - strtotime($t['started_at'])) / 60 : null, $tasks), static fn ($v) => $v !== null && $v >= 0));
        $byType = [];
        foreach ($tasks as $t) {
            $byType[$t['task_type']] = ($byType[$t['task_type']] ?? 0) + 1;
        }
        $rejections = db_connect()->table('audit_logs')->where('tenant_id', $this->context->requireTenantId())->where('action', 'housekeeping.inspection_rejected')
            ->where('created_at >=', $this->from . ' 00:00:00')->where('created_at <=', $this->to . ' 23:59:59')->countAllResults();
        $outOfService = $this->scope(db_connect()->table('housekeeping_room_statuses'), 'housekeeping_room_statuses')->where('status', 'out_of_service')->countAllResults();

        return [
            'summary' => [
                ['label' => 'Rooms cleaned', 'value' => count($tasks), 'format' => 'number'],
                ['label' => 'Average turnaround (minutes)', 'value' => $turnarounds === [] ? 0 : round(array_sum($turnarounds) / count($turnarounds), 1), 'format' => 'number'],
                ['label' => 'Inspection failures', 'value' => $rejections, 'format' => 'number'],
                ['label' => 'Out-of-service rooms (now)', 'value' => $outOfService, 'format' => 'number'],
            ],
            'tables' => [[
                'title' => 'Tasks completed by type', 'columns' => [['key' => 'task_type', 'label' => 'Task type'], ['key' => 'completed', 'label' => 'Completed', 'format' => 'number']],
                'rows' => array_map(static fn ($k, $v) => ['task_type' => str_replace('_', ' ', $k), 'completed' => $v], array_keys($byType), $byType),
            ]],
        ];
    }

    // ---- Helpers -------------------------------------------------------

    /** Tenant + branch restriction for a raw aggregate query. */
    private function scope(BaseBuilder $builder, string $table): BaseBuilder
    {
        $builder->where($table . '.tenant_id', $this->context->requireTenantId());
        if (db_connect()->fieldExists('branch_id', $table)) {
            $allowed = $this->context->branchIds();
            if ($allowed !== null) {
                $builder->whereIn($table . '.branch_id', $allowed === [] ? [''] : $allowed);
            }
            if ($this->branchId !== null) {
                $builder->where($table . '.branch_id', $this->branchId);
            }
        }

        return $builder;
    }

    private function bookingQuery(array $filters): BaseBuilder
    {
        $builder = $this->scope(db_connect()->table('bookings'), 'bookings')->where('bookings.deleted_at', null)
            ->where('bookings.starts_at <=', $this->to . ' 23:59:59')->where('bookings.ends_at >=', $this->from . ' 00:00:00');
        foreach (['source', 'status'] as $field) {
            if (! empty($filters[$field])) {
                $builder->where('bookings.' . $field, $filters[$field]);
            }
        }
        if (! empty($filters['resource_id'])) {
            $builder->whereIn('bookings.id', static fn (BaseBuilder $q) => $q->select('booking_id')->from('booking_items')->where('resource_id', $filters['resource_id']));
        }

        return $builder;
    }

    private function bookedHours(string $resourceId): float
    {
        $rows = $this->scope(db_connect()->table('booking_items'), 'booking_items')->select('booking_items.start_datetime, booking_items.end_datetime, booking_items.quantity')
            ->join('bookings', 'bookings.id = booking_items.booking_id')->where('booking_items.resource_id', $resourceId)
            ->whereNotIn('bookings.status', ['draft', 'cancelled', 'no_show'])->where('bookings.deleted_at', null)
            ->where('booking_items.start_datetime <=', $this->to . ' 23:59:59')->where('booking_items.end_datetime >=', $this->from . ' 00:00:00')->get()->getResultArray();
        $from = strtotime($this->from . ' 00:00:00');
        $to = strtotime($this->to . ' 23:59:59') + 1;
        $seconds = 0;
        foreach ($rows as $r) {
            $seconds += max(0, min($to, strtotime($r['end_datetime'])) - max($from, strtotime($r['start_datetime'])));
        }

        return $seconds / 3600;
    }

    private function allowed(array $report): bool
    {
        foreach ($report['modules'] as $module) {
            if (! service('moduleService')->isEnabled($module)) {
                return false;
            }
        }

        return service('permissionService')->has($report['permission']);
    }
}
