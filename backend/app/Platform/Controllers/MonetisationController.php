<?php

namespace App\Platform\Controllers;

use App\Modules\Marketplace\Models\CommissionModel;
use App\Modules\Marketplace\Models\MarketplacePromotionModel;
use App\Modules\Marketplace\Services\CommissionService;
use App\Platform\Services\PromotionService;
use App\Platform\Services\SubscriptionBillingService;
use CodeIgniter\HTTP\ResponseInterface;

/** Super admin: promotions, marketplace commissions and manual subscription payments. */
final class MonetisationController extends PlatformController
{
    public function promotions(): ResponseInterface
    {
        $filters = $this->validated([
            'status' => 'permit_empty|in_list[' . implode(',', MarketplacePromotionModel::STATUSES) . ']', 'promotion_type' => 'permit_empty|alpha_dash',
            'tenant_id' => 'permit_empty|is_uuid', 'payment_status' => 'permit_empty|in_list[unpaid,paid,waived]',
        ], $this->request->getGet() ?? []);

        return $this->ok((new PromotionService())->all($filters));
    }

    public function savePromotion(?string $id = null): ResponseInterface
    {
        $required = $id === null ? 'required' : 'permit_empty';
        $data = $this->validated([
            'tenant_id' => $required . '|is_uuid', 'title' => 'permit_empty|string|max_length[150]',
            'promotion_type' => $required . '|in_list[' . implode(',', MarketplacePromotionModel::TYPES) . ']', 'placement' => 'permit_empty|string|max_length[50]',
            'resource_id' => 'permit_empty|is_uuid', 'event_id' => 'permit_empty|is_uuid', 'starts_at' => 'permit_empty|string|max_length[25]',
            'ends_at' => 'permit_empty|string|max_length[25]', 'priority' => 'permit_empty|integer', 'status' => 'permit_empty|in_list[' . implode(',', MarketplacePromotionModel::STATUSES) . ']',
            'price' => 'permit_empty|decimal|greater_than_equal_to[0]', 'currency' => 'permit_empty|alpha|exact_length[3]',
            'billing_reference' => 'permit_empty|string|max_length[100]', 'payment_status' => 'permit_empty|in_list[unpaid,paid,waived]', 'notes' => 'permit_empty|string|max_length[500]',
        ]);
        $data['placement'] ??= $data['promotion_type'] ?? null;
        $promotion = (new PromotionService())->save(array_filter($data, static fn ($v) => $v !== null), $id);

        return $id === null ? $this->created($promotion, 'Promotion created.') : $this->ok($promotion, 'Promotion updated.');
    }

    public function deletePromotion(string $id): ResponseInterface
    {
        (new PromotionService())->delete($id);

        return $this->ok(null, 'Promotion removed.');
    }

    public function commissions(): ResponseInterface
    {
        $filters = $this->validated([
            'status' => 'permit_empty|in_list[' . implode(',', CommissionModel::STATUSES) . ']', 'tenant_id' => 'permit_empty|is_uuid', 'booking_source' => 'permit_empty|alpha_dash',
        ], $this->request->getGet() ?? []);
        $page = CommissionService::platformList($this->listParams(), $filters);

        return $this->paginated($page, '', ['summary' => CommissionService::platformSummary()]);
    }

    public function settleCommissions(): ResponseInterface
    {
        $data = $this->validated(['ids' => 'required|uuid_list', 'reference' => 'required|string|max_length[100]']);

        return $this->ok(['settled' => CommissionService::settle($data['ids'], $data['reference'])], 'Commissions settled.');
    }

    public function waiveCommission(string $id): ResponseInterface
    {
        $data = $this->validated(['note' => 'required|string|min_length[2]|max_length[500]']);

        return $this->ok(CommissionService::waive($id, $data['note']), 'Commission waived.');
    }

    public function subscriptionPayments(string $tenantId): ResponseInterface
    {
        return $this->ok((new SubscriptionBillingService())->history($tenantId));
    }

    public function recordSubscriptionPayment(string $tenantId): ResponseInterface
    {
        $data = $this->validated([
            'amount' => 'permit_empty|decimal|greater_than[0]', 'billing_cycle' => 'permit_empty|in_list[monthly,yearly]',
            'method' => 'permit_empty|alpha_dash', 'reference' => 'permit_empty|string|max_length[100]', 'notes' => 'permit_empty|string|max_length[500]',
        ]);

        return $this->created((new SubscriptionBillingService())->record($tenantId, $data, $this->context()->userId()), 'Subscription payment recorded.');
    }
}
