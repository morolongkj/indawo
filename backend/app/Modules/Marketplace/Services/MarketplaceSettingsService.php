<?php

namespace App\Modules\Marketplace\Services;

use App\Core\Audit\AuditService;
use App\Core\Tenancy\TenantContext;
use App\Modules\Marketplace\Models\MarketplaceProfileModel;

final class MarketplaceSettingsService
{
    public function __construct(private readonly TenantContext $context, private readonly AuditService $audit) {}

    public function current(): array
    {
        $row = (new MarketplaceProfileModel())->first();
        return $row === null ? $this->defaults() : $this->present($row);
    }

    public function update(array $data): array
    {
        $model = new MarketplaceProfileModel();
        $existing = $model->first();
        $row = array_intersect_key($data, array_flip(['marketplace_enabled', 'public_profile_enabled', 'headline', 'description', 'business_types']));
        foreach (['marketplace_enabled', 'public_profile_enabled'] as $flag) if (array_key_exists($flag, $row)) $row[$flag] = filter_var($row[$flag], FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
        if (isset($row['business_types'])) $row['business_types'] = array_values(array_unique(array_filter(array_map('trim', $row['business_types']))));
        if ($existing === null) $model->insert($row); else $model->update($existing['id'], $row);
        $this->audit->log('marketplace.profile_updated', 'marketplace_profile', $existing['id'] ?? null, $existing, $row);
        return $this->current();
    }

    private function defaults(): array
    {
        return ['marketplace_enabled' => false, 'public_profile_enabled' => true, 'headline' => null, 'description' => null, 'cover_image_url' => null, 'business_types' => [], 'is_featured' => false, 'is_promoted' => false];
    }

    private function present(array $row): array
    {
        return [
            'marketplace_enabled' => (bool) $row['marketplace_enabled'], 'public_profile_enabled' => (bool) $row['public_profile_enabled'],
            'headline' => $row['headline'], 'description' => $row['description'],
            'cover_image_url' => $row['cover_image_path'] ? base_url($row['cover_image_path']) : null,
            'business_types' => $row['business_types'] ?: [], 'is_featured' => (bool) $row['is_featured'], 'is_promoted' => (bool) $row['is_promoted'],
        ];
    }
}
