<?php

namespace App\Core\Portal;

use App\Core\Exceptions\NotFoundException;
use App\Core\Exceptions\UnauthorizedException;

/**
 * What the signed-in portal customer may see. A full session (emailed
 * login link) sees every record of the customer; a record-scoped session
 * (link returned by a public booking/ticket flow) sees only that record and
 * its commercial documents. Every portal query goes through these helpers.
 */
final class PortalScope
{
    public static function customerId(): string
    {
        return service('tenantContext')->customer()['id'] ?? throw new UnauthorizedException('Portal session required.');
    }

    public static function isFull(): bool
    {
        return service('tenantContext')->customerScope() === null;
    }

    /** @return list<string>|null null = all of the customer's bookings */
    public static function bookingIds(): ?array
    {
        return self::idsFor('booking');
    }

    /** @return list<string>|null */
    public static function ticketOrderIds(): ?array
    {
        return self::idsFor('ticket_order');
    }

    /** @return list<string>|null */
    public static function quotationIds(): ?array
    {
        $scope = service('tenantContext')->customerScope();
        if ($scope === null) {
            return null;
        }
        if ($scope['type'] === 'quotation') {
            return [$scope['id']];
        }
        $bookings = self::bookingIds();

        return $bookings === [] ? [] : self::column('quotations', 'id', 'booking_id', $bookings);
    }

    /** @return list<string>|null */
    public static function invoiceIds(): ?array
    {
        $scope = service('tenantContext')->customerScope();
        if ($scope === null) {
            return null;
        }

        return match ($scope['type']) {
            'invoice' => [$scope['id']],
            'booking' => self::column('invoices', 'id', 'booking_id', [$scope['id']]),
            'ticket_order' => self::column('invoices', 'id', 'source_id', [$scope['id']]),
            'quotation' => self::column('quotations', 'invoice_id', 'id', [$scope['id']]),
            default => [],
        };
    }

    /** Throws 404 unless $id is within the session (ids outside the scope look like missing records). */
    public static function assert(?array $allowed, string $id): void
    {
        if ($allowed !== null && ! in_array($id, $allowed, true)) {
            throw new NotFoundException('Not found.');
        }
    }

    /** Applies the scope to a model query on $column. */
    public static function apply(object $model, ?array $allowed, string $column = 'id'): object
    {
        if ($allowed !== null) {
            $model->whereIn($column, $allowed === [] ? [''] : $allowed);
        }

        return $model;
    }

    private static function idsFor(string $type): ?array
    {
        $scope = service('tenantContext')->customerScope();
        if ($scope === null) {
            return null;
        }

        return $scope['type'] === $type ? [$scope['id']] : [];
    }

    private static function column(string $table, string $select, string $where, array $values): array
    {
        $rows = db_connect()->table($table)->select($select)->where('tenant_id', service('tenantContext')->requireTenantId())
            ->whereIn($where, $values)->get()->getResultArray();

        return array_values(array_filter(array_column($rows, $select)));
    }
}
