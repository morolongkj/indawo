<?php

namespace App\Modules\Customers\Models;

use App\Core\Models\TenantScopedModel;

class CustomerModel extends TenantScopedModel
{
    public const TYPES = ['individual', 'company', 'government', 'ngo', 'institution'];
    public const STATUSES = ['active', 'inactive', 'blocked'];

    protected $table = 'customers';
    protected $useSoftDeletes = true;
    protected array $jsonFields = ['address', 'billing_address'];
    protected $allowedFields = [
        'customer_number', 'type', 'name', 'organisation_name', 'email', 'phone', 'alternate_phone',
        'id_number', 'registration_number', 'tax_number', 'address', 'billing_address', 'notes',
        'status', 'source', 'created_by', 'merged_into_id', 'merged_at',
    ];

    /** Fields a merge may take from the duplicate instead of the surviving customer. */
    public const MERGEABLE_FIELDS = [
        'type', 'name', 'organisation_name', 'email', 'phone', 'alternate_phone', 'id_number',
        'registration_number', 'tax_number', 'address', 'billing_address',
    ];
}
