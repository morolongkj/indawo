<?php

namespace App\Modules\Organisations\Controllers;

use App\Core\Http\ApiController;
use App\Core\Exceptions\NotFoundException;
use App\Modules\Marketplace\Models\MarketplaceProfileModel;
use App\Modules\Organisations\Services\OrganisationService;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Public organisation profile: GET /api/v1/public/{slug}/profile
 * (tenant resolved from the slug by the publicTenant filter).
 */
final class PublicOrganisationController extends ApiController
{
    public function show(): ResponseInterface
    {
        $marketplace = (new MarketplaceProfileModel())->first();
        if ($marketplace !== null && ! (bool) $marketplace['public_profile_enabled']) {
            throw new NotFoundException('Organisation not found.');
        }

        return $this->ok(OrganisationService::presentPublic($this->context()->tenant()));
    }
}
