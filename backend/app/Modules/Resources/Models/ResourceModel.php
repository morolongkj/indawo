<?php

namespace App\Modules\Resources\Models;

use App\Core\Models\TenantScopedModel;

/** Tenant- and branch-scoped: staff only see resources in their branches. */
class ResourceModel extends TenantScopedModel
{
    protected $table          = 'resources';
    protected $useSoftDeletes = true;
    protected ?string $branchColumn = 'branch_id';
    protected array $jsonFields = ['operating_hours', 'images', 'attributes', 'configuration'];
    protected $allowedFields  = [
        'branch_id', 'resource_type_id', 'name', 'code', 'description', 'capacity', 'quantity', 'booking_mode',
        'status', 'price', 'currency', 'deposit', 'minimum_duration', 'maximum_duration', 'buffer_before',
        'buffer_after', 'check_in_time', 'check_out_time', 'operating_hours', 'publicly_bookable',
        'requires_approval', 'images', 'attributes', 'configuration', 'sort_order',
    ];

    public const BOOKING_MODES = ['hourly', 'daily', 'nightly', 'multi_day', 'quantity', 'flexible'];
    public const STATUSES      = ['active', 'inactive', 'maintenance'];
}
