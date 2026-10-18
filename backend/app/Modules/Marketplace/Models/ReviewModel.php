<?php

namespace App\Modules\Marketplace\Models;

use App\Core\Models\TenantScopedModel;

class ReviewModel extends TenantScopedModel
{
    public const STATUSES = ['pending', 'published', 'hidden'];

    protected $table = 'marketplace_reviews';
    protected $allowedFields = [
        'customer_id', 'booking_id', 'resource_id', 'rating', 'title', 'body', 'reviewer_name', 'status',
        'response', 'responded_at', 'published_at',
    ];
}
