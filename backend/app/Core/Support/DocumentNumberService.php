<?php

namespace App\Core\Support;

use App\Core\Tenancy\TenantContext;

/**
 * Concurrency-safe, tenant-scoped document numbers: PREFIX-YYYY-0001.
 *
 * On MySQL the counter is created or incremented by a single atomic
 * INSERT ... ON DUPLICATE KEY UPDATE (exclusive row lock, no lock upgrade),
 * so two concurrent requests can never receive the same number. Must run inside the caller's transaction so a
 * rolled-back document also releases its number.
 */
final class DocumentNumberService
{
    public function __construct(private readonly TenantContext $context)
    {
    }

    public function next(string $prefix, ?string $period = null): string
    {
        $tenantId = $this->context->requireTenantId();
        $period ??= date('Y');
        $db = db_connect();

        return Transaction::run(function () use ($db, $tenantId, $prefix, $period): string {
            $now = date('Y-m-d H:i:s');
            if ($db->DBDriver === 'MySQLi') {
                // One atomic statement: creates the counter or increments it under an
                // exclusive row lock, and LAST_INSERT_ID() returns this connection's value.
                $db->query(
                    'INSERT INTO document_sequences (id, tenant_id, sequence_key, period, issued_count, created_at, updated_at) VALUES (?, ?, ?, ?, LAST_INSERT_ID(1), ?, ?)
                     ON DUPLICATE KEY UPDATE issued_count = LAST_INSERT_ID(issued_count + 1), updated_at = VALUES(updated_at)',
                    [Uuid::v7(), $tenantId, $prefix, $period, $now, $now],
                );
                $value = (int) $db->query('SELECT LAST_INSERT_ID() AS v')->getRowArray()['v'];
            } else {
                // SQLite serialises writers for the whole transaction.
                $db->query('INSERT OR IGNORE INTO document_sequences (id, tenant_id, sequence_key, period, issued_count, created_at, updated_at) VALUES (?, ?, ?, ?, 0, ?, ?)', [Uuid::v7(), $tenantId, $prefix, $period, $now, $now]);
                $db->query('UPDATE document_sequences SET issued_count = issued_count + 1, updated_at = ? WHERE tenant_id = ? AND sequence_key = ? AND period = ?', [$now, $tenantId, $prefix, $period]);
                $value = (int) $db->query('SELECT issued_count FROM document_sequences WHERE tenant_id = ? AND sequence_key = ? AND period = ?', [$tenantId, $prefix, $period])->getRowArray()['issued_count'];
            }

            return sprintf('%s-%s-%04d', $prefix, $period, $value);
        });
    }
}
