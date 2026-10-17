<?php

namespace App\Modules\Marketplace\Models;

use App\Core\Models\BaseModel;

class AdvertModel extends BaseModel
{
    public const PLACEMENTS = ['HOME_HERO_SECONDARY', 'HOME_AFTER_FEATURED', 'HOME_MID_BANNER', 'HOME_SIDEBAR', 'HOME_BEFORE_FOOTER', 'SEARCH_TOP', 'SEARCH_INLINE', 'TENANT_PAGE_BANNER', 'EVENT_PAGE_BANNER'];
    public const PAYMENT_STATUSES = ['unpaid', 'paid', 'waived'];
    public const TYPES = ['banner', 'card', 'promoted_tenant'];
    public const STATUSES = ['draft', 'scheduled', 'active', 'paused', 'expired'];
    protected $table = 'adverts';
    protected array $jsonFields = ['targeting'];
    protected $allowedFields = ['tenant_id', 'title', 'description', 'image_path', 'mobile_image_path', 'target_url', 'placement', 'advert_type', 'advertiser_name', 'start_at', 'end_at', 'priority', 'status', 'targeting', 'price', 'currency', 'billing_reference', 'payment_status', 'impressions', 'clicks'];
}
