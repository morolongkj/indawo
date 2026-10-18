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
        $moderation = (bool) (service('moduleService')->configuration($this->context->requireTenantId(), 'marketplace')['review_moderation'] ?? false);
        return [...($row === null ? $this->defaults() : $this->present($row)), 'review_moderation' => $moderation];
    }

    public function update(array $data): array
    {
        $model = new MarketplaceProfileModel();
        $existing = $model->first();
        $row = array_intersect_key($data, array_flip(['marketplace_enabled', 'public_profile_enabled', 'headline', 'description', 'business_types']));
        foreach (['marketplace_enabled', 'public_profile_enabled'] as $flag) if (array_key_exists($flag, $row)) $row[$flag] = filter_var($row[$flag], FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
        if (isset($row['business_types'])) $row['business_types'] = array_values(array_unique(array_filter(array_map('trim', $row['business_types']))));
        if (array_key_exists('review_moderation', $data)) {
            service('moduleService')->updateConfiguration($this->context->requireTenantId(), 'marketplace', ['review_moderation' => filter_var($data['review_moderation'], FILTER_VALIDATE_BOOLEAN)]);
        }
        if ($row !== []) {
            if ($existing === null) $model->insert($row); else $model->update($existing['id'], $row);
        }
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
            'cover_image_url' => service('storage')->publicUrl($row['cover_image_path']),
            'business_types' => $row['business_types'] ?: [], 'is_featured' => (bool) $row['is_featured'], 'is_promoted' => (bool) $row['is_promoted'],
        ];
    }
}
