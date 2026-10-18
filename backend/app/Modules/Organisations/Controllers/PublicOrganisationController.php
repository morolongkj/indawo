<?php

namespace App\Modules\Organisations\Controllers;

use App\Core\Http\ApiController;
use App\Core\Exceptions\NotFoundException;
use App\Modules\Branches\Models\BranchModel;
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

        // Branch locations with coordinates, for the storefront map.
        $locations = array_values(array_map(static fn ($b) => [
            'name' => $b['name'], 'city' => $b['city'], 'address' => $b['address_line1'],
            'lat' => (float) $b['latitude'], 'lng' => (float) $b['longitude'],
        ], array_filter(
            (new BranchModel())->where('is_active', 1)->orderBy('is_main', 'desc')->findAll(20),
            static fn ($b) => $b['latitude'] !== null && $b['longitude'] !== null && $b['latitude'] !== '' && $b['longitude'] !== '',
        )));

        return $this->ok([...OrganisationService::presentPublic($this->context()->tenant()), 'locations' => $locations]);
    }
}
