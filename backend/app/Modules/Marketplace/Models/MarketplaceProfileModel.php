<?php

namespace App\Modules\Marketplace\Models;

use App\Core\Models\TenantScopedModel;

class MarketplaceProfileModel extends TenantScopedModel
{
    protected $table = 'marketplace_profiles';
    protected array $jsonFields = ['business_types'];
    protected $allowedFields = ['marketplace_enabled', 'public_profile_enabled', 'headline', 'description', 'cover_image_path', 'business_types', 'is_featured', 'is_promoted', 'promotion_start', 'promotion_end', 'promotion_priority'];
}
