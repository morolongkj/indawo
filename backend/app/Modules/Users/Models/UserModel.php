<?php

namespace App\Modules\Users\Models;

use App\Core\Models\TenantScopedModel;

class UserModel extends TenantScopedModel
{
    protected $table          = 'users';
    protected $useSoftDeletes = true;
    protected $allowedFields  = [
        'name', 'email', 'phone', 'job_title', 'password_hash', 'status', 'all_branches',
        'last_login_at', 'password_changed_at',
    ];

    public const STATUSES = ['active', 'disabled'];

    public function findByEmail(string $email): ?array
    {
        return $this->where('email', strtolower(trim($email)))->first();
    }

    /**
     * Strip secrets before returning to clients.
     */
    public static function present(array $user): array
    {
        unset($user['password_hash'], $user['deleted_at']);
        $user['all_branches'] = (bool) (int) ($user['all_branches'] ?? 0);

        return $user;
    }
}
