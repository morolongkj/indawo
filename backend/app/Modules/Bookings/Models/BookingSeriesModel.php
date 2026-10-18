<?php

namespace App\Modules\Bookings\Models;

use App\Core\Models\TenantScopedModel;

class BookingSeriesModel extends TenantScopedModel
{
    public const STATUSES = ['active', 'cancelled'];

    protected $table = 'booking_series';
    protected $useSoftDeletes = true;
    protected ?string $branchColumn = 'branch_id';
    protected array $jsonFields = ['recurrence', 'template', 'skipped'];
    protected $allowedFields = [
        'branch_id', 'customer_id', 'title', 'status', 'recurrence', 'template', 'occurrence_count', 'skipped',
        'created_by', 'cancelled_at',
    ];
}
