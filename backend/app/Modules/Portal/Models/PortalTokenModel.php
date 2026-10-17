<?php

namespace App\Modules\Portal\Models;

use App\Core\Models\TenantScopedModel;

class PortalTokenModel extends TenantScopedModel
{
    protected $table = 'customer_portal_tokens';
    protected $useTimestamps = false;
    protected $allowedFields = ['customer_id', 'token_hash', 'purpose', 'scope', 'expires_at', 'used_at', 'created_at'];
}
