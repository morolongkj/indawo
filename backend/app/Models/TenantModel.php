<?php

namespace App\Models;

use App\Core\Models\BaseModel;

/**
 * Organisations (tenants). Not tenant-scoped itself: tenant users only ever
 * reach their own row through OrganisationService, which reads it by the
 * id in TenantContext.
 */
class TenantModel extends BaseModel
{
    protected $table          = 'tenants';
    protected $useSoftDeletes = true;
    protected array $jsonFields = ['branding', 'settings', 'address'];
    protected $allowedFields  = [
        'name', 'legal_name', 'slug', 'email', 'phone', 'website', 'country', 'currency',
        'timezone', 'locale', 'logo_path', 'address', 'tax_number', 'registration_number',
        'branding', 'settings', 'status', 'status_changed_at', 'trial_ends_at', 'suspended_at', 'cancelled_at',
    ];

    public const STATUSES = ['trial', 'active', 'past_due', 'suspended', 'cancelled'];

    /** Statuses in which tenant users may use the application. */
    public const OPERATIONAL_STATUSES = ['trial', 'active', 'past_due'];

    protected $beforeInsert = ['assignUuid', 'encodeJson', 'stampStatusChange'];
    protected $beforeUpdate = ['encodeJson', 'stampStatusChange'];

    protected function stampStatusChange(array $data): array
    {
        if (isset($data['data']['status']) && ! isset($data['data']['status_changed_at'])) {
            $data['data']['status_changed_at'] = date('Y-m-d H:i:s');
        }

        return $data;
    }

    public function findBySlug(string $slug): ?array
    {
        return $this->where('slug', strtolower($slug))->first();
    }
}
