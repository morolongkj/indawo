<?php

namespace App\Models;

use App\Core\Models\BaseModel;

/**
 * Append-only audit trail. Platform events have tenant_id = null. Tenant reads
 * go through AuditService::forTenant(), which always filters by tenant.
 */
class AuditLogModel extends BaseModel
{
    protected $table         = 'audit_logs';
    protected $updatedField  = '';
    protected array $jsonFields = ['old_values', 'new_values', 'metadata'];
    protected $allowedFields = [
        'tenant_id', 'actor_type', 'user_id', 'user_name', 'action', 'entity', 'entity_id',
        'old_values', 'new_values', 'metadata', 'ip_address', 'user_agent',
    ];
}
