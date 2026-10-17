<?php

namespace App\Models;

use App\Core\Models\BaseModel;

/**
 * Refresh tokens (stored hashed). Not tenant-scoped through the model because
 * they are looked up before any tenant context exists; every row still
 * carries tenant_id and AuthService verifies it.
 */
class RefreshTokenModel extends BaseModel
{
    protected $table         = 'refresh_tokens';
    protected $updatedField  = '';
    protected $allowedFields = [
        'subject_type', 'subject_id', 'tenant_id', 'family_id', 'token_hash', 'expires_at',
        'revoked_at', 'replaced_by', 'ip_address', 'user_agent',
    ];
    protected array $immutableFields = ['id'];
}
