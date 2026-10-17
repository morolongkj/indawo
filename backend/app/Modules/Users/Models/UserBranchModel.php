<?php

namespace App\Modules\Users\Models;

use App\Core\Models\TenantScopedModel;

class UserBranchModel extends TenantScopedModel
{
    protected $table         = 'user_branches';
    protected $useTimestamps = false;
    protected $allowedFields = ['user_id', 'branch_id'];

    /** @return list<string> */
    public function branchIdsFor(string $userId): array
    {
        return array_column($this->where('user_id', $userId)->findAll(), 'branch_id');
    }
}
