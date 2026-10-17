<?php

namespace App\Modules\Marketplace\Controllers;

use App\Core\Http\ApiController;
use App\Core\Support\Paginator;
use App\Modules\Marketplace\Models\CommissionModel;
use App\Modules\Marketplace\Models\MarketplacePromotionModel;
use CodeIgniter\HTTP\ResponseInterface;

/** Organisation view of its marketplace commission statement and paid promotions (read only). */
final class MarketplaceBillingController extends ApiController
{
    public function commissions(): ResponseInterface
    {
        $filters = $this->validated(['status' => 'permit_empty|in_list[' . implode(',', CommissionModel::STATUSES) . ']'], $this->request->getGet() ?? []);
        $model = new CommissionModel();
        if (! empty($filters['status'])) {
            $model->where('status', $filters['status']);
        }

        return $this->paginated(Paginator::paginate($model, $this->listParams(), ['reference'], ['created_at', 'commission_amount']));
    }

    public function promotions(): ResponseInterface
    {
        return $this->ok(array_map(
            static fn ($p) => array_diff_key($p, ['notes' => 1]),
            (new MarketplacePromotionModel())->orderBy('starts_at', 'desc')->findAll(100),
        ));
    }
}
