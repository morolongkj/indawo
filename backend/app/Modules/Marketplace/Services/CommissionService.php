<?php

namespace App\Modules\Marketplace\Services;

use App\Core\Exceptions\ConflictException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Exceptions\ValidationException;
use App\Core\Support\Money;
use App\Core\Support\Transaction;
use App\Models\PlatformSettingModel;
use App\Modules\Marketplace\Models\CommissionModel;
use CodeIgniter\Events\Events;

/**
 * Marketplace commission ledger.
 *
 *   pending  — created when a commissionable booking is confirmed
 *   earned   — the stay/event happened (booking completed) or tickets were paid
 *   reversed — the booking was cancelled before it was earned
 *   waived   — platform decision
 *   settled  — collected from the organisation (with a settlement reference)
 *
 * Rates come from super-admin platform settings per booking source; they
 * are snapshotted on each row so later rate changes never rewrite history.
 */
final class CommissionService
{
    public const SOURCES = ['internal', 'walk_in', 'phone', 'public_booking_page', 'marketplace', 'api'];

    /** @return array{rates: array<string, float>, platform_fee: float} */
    public static function rules(): array
    {
        $settings = new PlatformSettingModel();
        $rates = $settings->get('commission_rates');

        return [
            'rates' => array_map('floatval', is_array($rates) ? $rates : PlatformSettingModel::DEFAULTS['commission_rates']),
            'platform_fee' => (float) $settings->get('commission_platform_fee'),
        ];
    }

    /** Idempotent: one commission row per source record. Runs inside the tenant context. */
    public static function record(string $sourceType, string $sourceId, ?string $bookingId, string $reference, string $bookingSource, int $grossCents, string $currency, string $status): ?array
    {
        $rules = self::rules();
        $percentage = $rules['rates'][$bookingSource] ?? 0.0;
        $fee = $bookingSource === 'marketplace' ? Money::cents($rules['platform_fee']) : 0;
        if ($percentage <= 0 && $fee <= 0) {
            return null;
        }
        $existing = (new CommissionModel())->where('source_type', $sourceType)->where('source_id', $sourceId)->first();
        if ($existing !== null) {
            return $existing;
        }
        $id = (new CommissionModel())->create([
            'source_type' => $sourceType, 'source_id' => $sourceId, 'booking_id' => $bookingId, 'reference' => $reference,
            'booking_source' => $bookingSource, 'gross_amount' => Money::amount($grossCents), 'commission_percentage' => round($percentage, 2),
            'commission_amount' => Money::amount(Money::percentOf($grossCents, $percentage)), 'platform_fee' => Money::amount($fee),
            'currency' => $currency, 'status' => $status, 'earned_at' => $status === 'earned' ? date('Y-m-d H:i:s') : null,
        ]);
        service('audit')->log('commission.created', 'marketplace_commission', $id, null, ['source' => $sourceType . ':' . $sourceId, 'rate' => $percentage, 'status' => $status]);

        return (new CommissionModel())->find($id);
    }

    public static function onBookingStatusChanged(array $e): void
    {
        $context = service('tenantContext');
        if (! $context->hasTenant()) {
            return;
        }
        $booking = db_connect()->table('bookings')->where('id', $e['booking_id'])->where('tenant_id', $context->tenantId())->get()->getRowArray();
        if ($booking === null) {
            return;
        }
        if ($e['to'] === 'confirmed') {
            self::record('booking', $booking['id'], $booking['id'], $booking['booking_number'], $booking['source'], Money::cents($booking['total']), $booking['currency'], 'pending');

            return;
        }
        $row = (new CommissionModel())->where('source_type', 'booking')->where('source_id', $booking['id'])->first();
        if ($row === null) {
            return;
        }
        if (in_array($e['to'], ['completed', 'no_show'], true) && $row['status'] === 'pending') {
            self::move($row, 'earned', ['earned_at' => date('Y-m-d H:i:s')]);
        } elseif ($e['to'] === 'cancelled' && $row['status'] === 'pending') {
            self::move($row, 'reversed', ['notes' => 'Booking cancelled']);
        }
    }

    public static function onTicketsIssued(array $e): void
    {
        $context = service('tenantContext');
        if (! $context->hasTenant()) {
            return;
        }
        $order = db_connect()->table('ticket_orders')->where('id', $e['order_id'])->where('tenant_id', $context->tenantId())->get()->getRowArray();
        if ($order !== null && $order['source'] === 'marketplace') {
            self::record('ticket_order', $order['id'], null, $order['order_number'], 'marketplace', Money::cents($order['total']), $order['currency'], 'earned');
        }
    }

    public static function onTicketOrderClosed(array $e): void
    {
        $row = (new CommissionModel())->where('source_type', 'ticket_order')->where('source_id', $e['order_id'])->first();
        if ($row !== null && in_array($row['status'], ['pending', 'earned'], true)) {
            self::move($row, 'reversed', ['notes' => 'Tickets refunded']);
        }
    }

    // ---- Platform (cross-tenant, trusted) -----------------------------

    public static function platformList(array $params, array $filters): array
    {
        $builder = db_connect()->table('marketplace_commissions c')->select('c.*, t.name AS tenant_name, t.slug AS tenant_slug')->join('tenants t', 't.id = c.tenant_id');
        foreach (['status', 'tenant_id', 'booking_source'] as $field) {
            if (! empty($filters[$field])) {
                $builder->where('c.' . $field, $filters[$field]);
            }
        }
        if (! empty($params['search'])) {
            $builder->groupStart()->like('c.reference', $params['search'])->orLike('t.name', $params['search'])->groupEnd();
        }
        $total = $builder->countAllResults(false);
        $items = $builder->orderBy('c.created_at', 'desc')->limit($params['per_page'], ($params['page'] - 1) * $params['per_page'])->get()->getResultArray();

        return ['items' => $items, 'total' => $total, 'page' => $params['page'], 'per_page' => $params['per_page']];
    }

    public static function platformSummary(): array
    {
        $rows = db_connect()->table('marketplace_commissions')->select('status, currency, SUM(commission_amount + platform_fee) AS amount, COUNT(*) AS n')
            ->groupBy(['status', 'currency'])->get()->getResultArray();

        return array_map(static fn ($r) => ['status' => $r['status'], 'currency' => $r['currency'], 'amount' => Money::round($r['amount']), 'count' => (int) $r['n']], $rows);
    }

    /** Marks earned commissions as settled (collected), in one transaction. */
    public static function settle(array $ids, string $reference): int
    {
        if ($ids === [] || trim($reference) === '') {
            throw new ValidationException('Choose commissions and enter a settlement reference.', ['reference' => 'Reference is required.']);
        }

        return Transaction::run(static function () use ($ids, $reference): int {
            $rows = db_connect()->table('marketplace_commissions')->whereIn('id', $ids)->get()->getResultArray();
            if (count($rows) !== count(array_unique($ids)) || array_filter($rows, static fn ($r) => $r['status'] !== 'earned') !== []) {
                throw new ConflictException('Only earned commissions can be settled.', [], 'COMMISSION_NOT_EARNED');
            }
            db_connect()->table('marketplace_commissions')->whereIn('id', $ids)->where('status', 'earned')
                ->update(['status' => 'settled', 'settled_at' => date('Y-m-d H:i:s'), 'settlement_reference' => mb_substr(trim($reference), 0, 100), 'updated_at' => date('Y-m-d H:i:s')]);
            foreach ($rows as $row) {
                service('audit')->log('commission.settled', 'marketplace_commission', $row['id'], ['status' => 'earned'], ['status' => 'settled', 'reference' => $reference], tenantId: $row['tenant_id']);
            }

            return count($rows);
        });
    }

    public static function waive(string $id, string $note): array
    {
        $row = db_connect()->table('marketplace_commissions')->where('id', $id)->get()->getRowArray() ?? throw new NotFoundException('Commission not found.');
        if (! in_array($row['status'], ['pending', 'earned'], true)) {
            throw new ConflictException('Only open commissions can be waived.', [], 'COMMISSION_CLOSED');
        }
        db_connect()->table('marketplace_commissions')->where('id', $id)->update(['status' => 'waived', 'notes' => mb_substr($note, 0, 500), 'updated_at' => date('Y-m-d H:i:s')]);
        service('audit')->log('commission.waived', 'marketplace_commission', $id, ['status' => $row['status']], ['status' => 'waived', 'note' => $note], tenantId: $row['tenant_id']);

        return db_connect()->table('marketplace_commissions')->where('id', $id)->get()->getRowArray();
    }

    private static function move(array $row, string $status, array $extra = []): void
    {
        (new CommissionModel())->update($row['id'], ['status' => $status, ...$extra]);
        service('audit')->log('commission.' . $status, 'marketplace_commission', $row['id'], ['status' => $row['status']], ['status' => $status]);
        Events::trigger('commission.changed', ['commission_id' => $row['id'], 'status' => $status]);
    }
}
