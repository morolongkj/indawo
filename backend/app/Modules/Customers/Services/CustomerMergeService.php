<?php

namespace App\Modules\Customers\Services;

use App\Core\Audit\AuditService;
use App\Core\Exceptions\NotFoundException;
use App\Core\Exceptions\ValidationException;
use App\Core\Support\Transaction;
use App\Core\Tenancy\TenantContext;
use App\Modules\Customers\Models\CustomerModel;
use CodeIgniter\Database\BaseConnection;

/**
 * Finds likely duplicate customers and merges a duplicate into a surviving
 * customer. Every tenant table with a customer_id column (bookings, stays,
 * quotations, invoices, payments, tickets, catering, documents, portal …) is
 * discovered from the schema, so a new module's records follow a merge
 * without registering anything. The duplicate is soft-deleted and keeps a
 * merged_into_id tombstone; audit history is never rewritten.
 */
final class CustomerMergeService
{
    /** Tables whose customer references are history or identity, never repointed. */
    private const SKIP_TABLES = ['customers', 'audit_logs', 'migrations'];

    /** Polymorphic references: [table, type column, id column]. */
    private const POLYMORPHIC = [
        ['documents', 'owner_type', 'owner_id'],
        ['notifications', 'entity_type', 'entity_id'],
        ['notification_messages', 'recipient_type', 'recipient_id'],
        ['notification_messages', 'entity_type', 'entity_id'],
    ];

    /** Extra plain columns that hold a customer id under another name. */
    private const EXTRA_COLUMNS = [['documents', 'uploaded_by_customer']];

    /** Portal links are credentials for the duplicate: revoke, never transfer. */
    private const REVOKE_TABLES = ['customer_portal_tokens'];

    private ?array $tables = null;

    public function __construct(
        private readonly TenantContext $context,
        private readonly AuditService $audit,
    ) {
    }

    /**
     * Groups of active/inactive customers sharing an email, a phone number
     * (last 8 digits) or the same normalised name.
     *
     * @return list<array{reasons:list<string>, customers:list<array>}>
     */
    public function duplicates(int $limit = 50): array
    {
        $rows = (new CustomerModel())
            ->select('id, customer_number, type, name, organisation_name, email, phone, status, source, created_at')
            ->orderBy('created_at')->orderBy('id')->findAll();
        $byId = array_column($rows, null, 'id');

        $parent = array_combine(array_keys($byId), array_keys($byId));
        $find = static function (string $id) use (&$parent): string {
            while ($parent[$id] !== $id) {
                $parent[$id] = $parent[$parent[$id]];
                $id = $parent[$id];
            }

            return $id;
        };
        $reasons = [];
        foreach (['email', 'phone', 'name'] as $kind) {
            $buckets = [];
            foreach ($rows as $row) {
                $key = $this->matchKey($kind, $row);
                if ($key !== null) {
                    $buckets[$key][] = $row['id'];
                }
            }
            foreach ($buckets as $ids) {
                if (count($ids) < 2) {
                    continue;
                }
                foreach ($ids as $id) {
                    $reasons[$id][$kind] = true;
                    $a = $find($ids[0]);
                    $b = $find($id);
                    if ($a !== $b) {
                        $parent[$b] = $a;
                    }
                }
            }
        }

        $groups = [];
        foreach (array_keys($byId) as $id) {
            if (! isset($reasons[$id])) {
                continue;
            }
            $groups[$find($id)][] = $id;
        }
        $out = [];
        foreach ($groups as $ids) {
            if (count($ids) < 2) {
                continue;
            }
            $kinds = [];
            foreach ($ids as $id) {
                $kinds += $reasons[$id];
            }
            $out[] = [
                'reasons' => array_keys($kinds),
                'customers' => array_map(static fn ($id) => CustomerService::present($byId[$id]), $ids),
            ];
        }
        usort($out, static fn ($a, $b) => count($b['customers']) <=> count($a['customers']));

        return array_slice($out, 0, $limit);
    }

    /** What a merge would move: record counts per table for the duplicate. */
    public function preview(string $targetId, string $sourceId): array
    {
        [$target, $source] = $this->pair($targetId, $sourceId);

        return [
            'target' => CustomerService::present($target),
            'source' => CustomerService::present($source),
            'records' => $this->counts($source['id']),
            'mergeable_fields' => CustomerModel::MERGEABLE_FIELDS,
        ];
    }

    /**
     * Merges $sourceId into $targetId. The target keeps its own details,
     * blank target fields are filled from the duplicate, and $takeFields
     * explicitly take the duplicate's value. Notes are combined. A blocked
     * duplicate blocks the merged customer.
     *
     * @param list<string> $takeFields
     */
    public function merge(string $targetId, string $sourceId, array $takeFields = []): array
    {
        [$target, $source] = $this->pair($targetId, $sourceId);
        $unknown = array_diff($takeFields, CustomerModel::MERGEABLE_FIELDS);
        if ($unknown !== []) {
            throw new ValidationException('Unknown customer fields.', ['fields' => 'Unknown: ' . implode(', ', $unknown)]);
        }

        $update = [];
        foreach (CustomerModel::MERGEABLE_FIELDS as $field) {
            $take = in_array($field, $takeFields, true) || $this->blank($target[$field] ?? null);
            if ($take && ! $this->blank($source[$field] ?? null) && $source[$field] !== $target[$field]) {
                $update[$field] = $source[$field];
            }
        }
        $notes = array_filter([trim((string) $target['notes']), trim((string) $source['notes'])]);
        if (count($notes) === 2) {
            $update['notes'] = $notes[0] . "\n\n— Merged from {$source['customer_number']} —\n" . $notes[1];
        } elseif ($this->blank($target['notes']) && ! $this->blank($source['notes'])) {
            $update['notes'] = $source['notes'];
        }
        if ($source['status'] === 'blocked' && $target['status'] !== 'blocked') {
            $update['status'] = 'blocked';
        }

        $tenantId = $this->context->requireTenantId();
        $moved = Transaction::run(function () use ($tenantId, $target, $source, $update): array {
            $db = db_connect();
            $moved = [];
            foreach ($this->references() as [$table, $column, $typeColumn]) {
                $builder = $db->table($table)->where('tenant_id', $tenantId)->where($column, $source['id']);
                if ($typeColumn !== null) {
                    $builder->where($typeColumn, 'customer');
                }
                $builder->update([$column => $target['id']]);
                $affected = $db->affectedRows();
                if ($affected > 0) {
                    $moved[$table] = ($moved[$table] ?? 0) + $affected;
                }
            }
            foreach (self::REVOKE_TABLES as $table) {
                if ($this->hasTable($table)) {
                    $db->table($table)->where('tenant_id', $tenantId)->where('customer_id', $source['id'])->delete();
                }
            }
            if ($update !== []) {
                (new CustomerModel())->update($target['id'], $update);
            }
            (new CustomerModel())->update($source['id'], ['merged_into_id' => $target['id'], 'merged_at' => date('Y-m-d H:i:s')]);
            (new CustomerModel())->delete($source['id']);

            return $moved;
        });

        $this->audit->log('customer.merged', 'customer', $target['id'], [
            'source_id' => $source['id'], 'source_number' => $source['customer_number'],
        ], ['fields' => array_keys($update), 'moved' => $moved]);

        return ['customer' => (new CustomerService($this->context, $this->audit))->find($target['id']), 'moved' => $moved];
    }

    // ---------------------------------------------------------------------

    private function pair(string $targetId, string $sourceId): array
    {
        if ($targetId === $sourceId) {
            throw new ValidationException('Choose two different customers.', ['source_id' => 'A customer cannot be merged into itself.']);
        }
        $target = (new CustomerModel())->find($targetId) ?? throw new NotFoundException('Customer not found.');
        $source = (new CustomerModel())->find($sourceId) ?? throw new ValidationException('Unknown duplicate customer.', ['source_id' => 'Unknown customer.']);

        return [$target, $source];
    }

    /** @return array<string, int> */
    private function counts(string $customerId): array
    {
        $db = db_connect();
        $tenantId = $this->context->requireTenantId();
        $out = [];
        foreach ($this->references() as [$table, $column, $typeColumn]) {
            $builder = $db->table($table)->where('tenant_id', $tenantId)->where($column, $customerId);
            if ($typeColumn !== null) {
                $builder->where($typeColumn, 'customer');
            }
            $count = $builder->countAllResults();
            if ($count > 0) {
                $out[$table] = ($out[$table] ?? 0) + $count;
            }
        }
        ksort($out);

        return $out;
    }

    /** @return list<array{string, string, ?string}> [table, column, type column] */
    private function references(): array
    {
        $refs = [];
        foreach ($this->tables() as $table => $fields) {
            if (in_array($table, [...self::SKIP_TABLES, ...self::REVOKE_TABLES], true) || ! in_array('tenant_id', $fields, true)) {
                continue;
            }
            if (in_array('customer_id', $fields, true)) {
                $refs[] = [$table, 'customer_id', null];
            }
        }
        foreach (self::EXTRA_COLUMNS as [$table, $column]) {
            if (in_array($column, $this->tables()[$table] ?? [], true)) {
                $refs[] = [$table, $column, null];
            }
        }
        foreach (self::POLYMORPHIC as [$table, $type, $column]) {
            if (in_array($column, $this->tables()[$table] ?? [], true)) {
                $refs[] = [$table, $column, $type];
            }
        }

        return $refs;
    }

    /** @return array<string, list<string>> unprefixed table => columns */
    private function tables(): array
    {
        if ($this->tables !== null) {
            return $this->tables;
        }
        /** @var BaseConnection $db */
        $db = db_connect();
        $prefix = $db->DBPrefix;
        $this->tables = [];
        foreach ($db->listTables() as $name) {
            if ($prefix !== '' && ! str_starts_with($name, $prefix)) {
                continue;
            }
            $table = substr($name, strlen($prefix));
            $this->tables[$table] = $db->getFieldNames($table);
        }

        return $this->tables;
    }

    private function hasTable(string $table): bool
    {
        return isset($this->tables()[$table]);
    }

    private function matchKey(string $kind, array $row): ?string
    {
        switch ($kind) {
            case 'email':
                $email = strtolower(trim((string) $row['email']));

                return $email !== '' ? $email : null;
            case 'phone':
                $digits = preg_replace('/\D+/', '', (string) $row['phone']);

                return strlen($digits) >= 7 ? substr($digits, -8) : null;
            default:
                $name = strtolower(trim(preg_replace('/\s+/', ' ', (string) $row['name'])));
                $org = strtolower(trim(preg_replace('/\s+/', ' ', (string) $row['organisation_name'])));

                return mb_strlen($name) >= 3 ? $name . '|' . $org : null;
        }
    }

    private function blank(mixed $value): bool
    {
        return $value === null || $value === '' || $value === [];
    }
}
