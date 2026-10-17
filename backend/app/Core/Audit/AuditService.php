<?php

namespace App\Core\Audit;

use App\Core\Tenancy\TenantContext;
use App\Models\AuditLogModel;
use CodeIgniter\HTTP\IncomingRequest;

/**
 * Append-only audit trail for security- and money-relevant actions.
 * Sensitive values (passwords, tokens) are always masked.
 */
final class AuditService
{
    private const MASKED = ['password', 'password_hash', 'token', 'token_hash', 'refresh_token', 'secret'];

    public function __construct(private readonly TenantContext $context)
    {
    }

    public function log(
        string $action,
        ?string $entity = null,
        ?string $entityId = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        array $metadata = [],
        ?string $tenantId = null,
        ?array $actor = null,
        ?string $actorType = null,
    ): void {
        $request = service('request');
        $actor ??= $this->context->user();

        (new AuditLogModel())->insert([
            'tenant_id'  => $tenantId ?? $this->context->tenantId(),
            'actor_type' => $actorType ?? $this->context->actorType() ?? TenantContext::ACTOR_SYSTEM,
            'user_id'    => $actor['id'] ?? null,
            'user_name'  => $actor['name'] ?? ($actor['email'] ?? null),
            'action'     => $action,
            'entity'     => $entity,
            'entity_id'  => $entityId,
            'old_values' => $oldValues === null ? null : $this->mask($oldValues),
            'new_values' => $newValues === null ? null : $this->mask($newValues),
            'metadata'   => $metadata === [] ? null : $metadata,
            'ip_address' => $request instanceof IncomingRequest ? $request->getIPAddress() : null,
            'user_agent' => $request instanceof IncomingRequest ? mb_substr((string) $request->getUserAgent(), 0, 255) : null,
        ]);
    }

    /**
     * Tenant-facing audit log listing. Always filtered to one tenant.
     */
    public function paginateForTenant(string $tenantId, array $params, array $filters = []): array
    {
        return $this->paginate(array_merge($filters, ['tenant_id' => $tenantId]), $params);
    }

    /**
     * Platform-wide listing (super admin). tenant_id filter optional.
     */
    public function paginate(array $filters, array $params): array
    {
        $model = new AuditLogModel();

        if (array_key_exists('tenant_id', $filters) && $filters['tenant_id'] !== null) {
            $model->where('tenant_id', $filters['tenant_id']);
        }
        foreach (['action', 'entity', 'entity_id', 'user_id', 'actor_type'] as $field) {
            if (! empty($filters[$field])) {
                $model->where($field, $filters[$field]);
            }
        }
        if (! empty($filters['from'])) {
            $model->where('created_at >=', $filters['from']);
        }
        if (! empty($filters['to'])) {
            $model->where('created_at <=', $filters['to'] . ' 23:59:59');
        }
        if (! empty($params['search'])) {
            $model->groupStart()->like('action', $params['search'])->orLike('user_name', $params['search'])->orLike('entity', $params['search'])->groupEnd();
        }

        $total = $model->countAllResults(false);
        $items = $model->orderBy('created_at', 'desc')->orderBy('id', 'desc')
            ->findAll($params['per_page'], ($params['page'] - 1) * $params['per_page']);

        return ['items' => $items, 'total' => $total, 'page' => $params['page'], 'per_page' => $params['per_page']];
    }

    private function mask(array $values): array
    {
        foreach ($values as $key => $value) {
            if (in_array($key, self::MASKED, true)) {
                $values[$key] = '***';
            } elseif (is_array($value)) {
                $values[$key] = $this->mask($value);
            }
        }

        return $values;
    }
}
