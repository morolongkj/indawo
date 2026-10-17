<?php

namespace App\Modules\Resources\Controllers;

use App\Core\Http\ApiController;
use App\Modules\Resources\Services\ResourceService;
use CodeIgniter\HTTP\ResponseInterface;

/** GET /api/v1/public/{slug}/resources — publicly bookable, active resources. */
final class PublicResourcesController extends ApiController
{
    public function index(): ResponseInterface
    {
        return $this->ok((new ResourceService($this->context(), service('audit')))->publicCatalog());
    }
}
