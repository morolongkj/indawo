<?php

namespace App\Modules\Branches\Models;

use App\Core\Models\TenantScopedModel;

/**
 * Branches are both tenant-scoped and branch-scoped: users restricted to
 * certain branches only ever see those branches.
 */
class BranchModel extends TenantScopedModel
{
    protected $table          = 'branches';
    protected $useSoftDeletes = true;
    protected ?string $branchColumn = 'id';
    protected array $jsonFields = ['operating_hours'];
    protected $allowedFields  = [
        'name', 'code', 'email', 'phone', 'address_line1', 'address_line2', 'city', 'region',
        'postal_code', 'country', 'timezone', 'latitude', 'longitude', 'operating_hours',
        'is_main', 'is_active',
    ];
}
