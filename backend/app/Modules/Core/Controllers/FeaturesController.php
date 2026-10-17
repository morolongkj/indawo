<?php

namespace App\Modules\Core\Controllers;

use App\Core\Http\ApiController;
use CodeIgniter\HTTP\ResponseInterface;

final class FeaturesController extends ApiController
{
    public function index(): ResponseInterface
    {
        return $this->ok(service('featureService')->listFor($this->context()->requireTenantId()));
    }

    public function update(string $key): ResponseInterface
    {
        $input    = $this->validated(['enabled' => 'required|bool_like']);
        $tenantId = $this->context()->requireTenantId();
        service('featureService')->set($tenantId, $key, filter_var($input['enabled'], FILTER_VALIDATE_BOOLEAN));

        return $this->ok(service('featureService')->listFor($tenantId), 'Feature updated.');
    }
}
