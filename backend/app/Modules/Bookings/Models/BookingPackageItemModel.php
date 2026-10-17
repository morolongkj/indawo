<?php

namespace App\Modules\Bookings\Models;

use App\Core\Models\TenantScopedModel;

class BookingPackageItemModel extends TenantScopedModel
{
    public const COMPONENT_TYPES = ['resource', 'room_type', 'meal_package', 'equipment', 'service', 'extra'];

    protected $table = 'booking_package_items';
    protected $allowedFields = ['package_id', 'component_type', 'reference_id', 'description', 'quantity', 'notes', 'sort_order'];
}
