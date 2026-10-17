<?php

namespace App\Platform\Services;

use App\Core\Exceptions\NotFoundException;
use App\Core\Exceptions\ValidationException;
use App\Core\Support\Money;
use App\Models\TenantModel;
use App\Modules\Marketplace\Models\MarketplacePromotionModel;

/** Super-admin management of paid tenant promotions (featured listings, spotlights, search boosts). */
final class PromotionService
{
    public function all(array $filters = []): array
    {
        $builder = db_connect()->table('marketplace_promotions p')->select('p.*, t.name AS tenant_name, t.slug AS tenant_slug')->join('tenants t', 't.id = p.tenant_id');
        foreach (['status', 'promotion_type', 'tenant_id', 'payment_status'] as $field) {
            if (! empty($filters[$field])) {
                $builder->where('p.' . $field, $filters[$field]);
            }
        }

        return $builder->orderBy('p.created_at', 'desc')->get()->getResultArray();
    }

    public function save(array $data, ?string $id = null): array
    {
        $existing = $id !== null ? (db_connect()->table('marketplace_promotions')->where('id', $id)->get()->getRowArray() ?? throw new NotFoundException('Promotion not found.')) : null;
        $tenantId = $existing['tenant_id'] ?? ($data['tenant_id'] ?? '');
        $tenant = (new TenantModel())->find($tenantId) ?? throw new ValidationException('Select an organisation.', ['tenant_id' => 'Unknown organisation.']);
        $row = array_intersect_key($data, array_flip(['title', 'promotion_type', 'placement', 'priority', 'status', 'currency', 'billing_reference', 'payment_status', 'notes']));
        if (array_key_exists('price', $data)) {
            $row['price'] = Money::round($data['price']);
        }
        if ($existing === null && empty($row['placement'])) {
            $row['placement'] = $row['promotion_type'] ?? 'featured_tenant';
        }
        foreach (['starts_at', 'ends_at'] as $field) {
            if (array_key_exists($field, $data)) {
                $row[$field] = empty($data[$field]) ? null : date('Y-m-d H:i:s', strtotime((string) $data[$field]) ?: throw new ValidationException('Invalid date.', [$field => 'Invalid date.']));
            }
        }
        $starts = $row['starts_at'] ?? $existing['starts_at'] ?? null;
        $ends = $row['ends_at'] ?? $existing['ends_at'] ?? null;
        if ($starts !== null && $ends !== null && $ends <= $starts) {
            throw new ValidationException('The promotion must end after it starts.', ['ends_at' => 'Choose a later end date.']);
        }
        // Targets must belong to the promoted organisation.
        foreach (['resource_id' => 'resources', 'event_id' => 'events'] as $field => $table) {
            if (array_key_exists($field, $data)) {
                $row[$field] = empty($data[$field]) ? null : $data[$field];
                if ($row[$field] !== null && db_connect()->table($table)->where('id', $row[$field])->where('tenant_id', $tenant['id'])->countAllResults() === 0) {
                    throw new ValidationException('That listing does not belong to the organisation.', [$field => 'Unknown listing.']);
                }
            }
        }

        $model = (new MarketplacePromotionModel())->forTenant($tenant['id']);
        if ($existing !== null) {
            $model->update($id, $row);
            service('audit')->log('promotion.updated', 'marketplace_promotion', $id, array_intersect_key($existing, $row), $row, tenantId: $tenant['id']);
        } else {
            $id = $model->create($row + ['status' => 'draft', 'currency' => 'USD', 'payment_status' => 'unpaid']);
            service('audit')->log('promotion.created', 'marketplace_promotion', $id, null, $row, tenantId: $tenant['id']);
        }

        return current(array_filter($this->all(), static fn ($p) => $p['id'] === $id));
    }

    public function delete(string $id): void
    {
        $row = db_connect()->table('marketplace_promotions')->where('id', $id)->get()->getRowArray() ?? throw new NotFoundException('Promotion not found.');
        (new MarketplacePromotionModel())->forTenant($row['tenant_id'])->delete($id);
        service('audit')->log('promotion.deleted', 'marketplace_promotion', $id, ['title' => $row['title']], null, tenantId: $row['tenant_id']);
    }
}
