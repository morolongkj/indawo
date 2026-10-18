<?php

namespace App\Modules\Marketplace\Controllers;

use App\Core\Http\ApiController;
use App\Modules\Marketplace\Services\MarketplaceSettingsService;
use CodeIgniter\HTTP\ResponseInterface;

final class MarketplaceSettingsController extends ApiController
{
    private function service(): MarketplaceSettingsService { return new MarketplaceSettingsService($this->context(), service('audit')); }
    public function show(): ResponseInterface { return $this->ok($this->service()->current()); }
    public function update(): ResponseInterface
    {
        $data = $this->validated([
            // `required` treats boolean false as empty; these switches must be
            // able to persist an explicit false value from JSON clients.
            'marketplace_enabled' => 'permit_empty|bool_like', 'public_profile_enabled' => 'permit_empty|bool_like',
            'headline' => 'permit_empty|string|max_length[191]', 'description' => 'permit_empty|string|max_length[2000]',
            'business_types' => 'permit_empty|is_array_value', 'review_moderation' => 'permit_empty|bool_like',
        ]);
        return $this->ok($this->service()->update($data), 'Marketplace listing updated.');
    }
}
