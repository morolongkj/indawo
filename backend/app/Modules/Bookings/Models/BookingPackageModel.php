<?php

namespace App\Modules\Bookings\Models;

use App\Core\Models\TenantScopedModel;

class BookingPackageModel extends TenantScopedModel
{
    public const TYPES = ['wedding', 'conference', 'corporate_retreat', 'accommodation', 'celebration', 'other'];
    public const PRICING_TYPES = ['fixed', 'per_person', 'per_hour', 'per_day', 'per_night'];

    protected $table = 'booking_packages';
    protected $useSoftDeletes = true;
    protected $allowedFields = ['name', 'description', 'package_type', 'pricing_type', 'price', 'currency', 'minimum_quantity', 'is_public', 'active'];
}
