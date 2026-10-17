<?php

namespace App\Modules\Marketplace\Models;

use App\Core\Models\TenantScopedModel;

class MarketplacePromotionModel extends TenantScopedModel
{
    public const TYPES = ['featured_tenant', 'featured_resource', 'homepage_spotlight', 'search_boost', 'featured_event'];
    public const PAYMENT_STATUSES = ['unpaid', 'paid', 'waived'];
    public const STATUSES = ['draft', 'scheduled', 'active', 'paused', 'expired'];
    protected $table = 'marketplace_promotions';
    protected $allowedFields = ['resource_id', 'event_id', 'title', 'promotion_type', 'placement', 'starts_at', 'ends_at', 'priority', 'status', 'price', 'currency', 'billing_reference', 'payment_status', 'notes'];
}
