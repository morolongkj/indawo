<?php

namespace App\Modules\Core\Controllers;

use App\Core\Http\ApiController;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Tenant module activation. Entitlement (plan) and dependency rules are
 * enforced by ModuleService.
 */
final class ModulesController extends ApiController
{
    public function index(): ResponseInterface
    {
        return $this->ok(service('moduleService')->catalogFor($this->context()->requireTenantId()));
    }

    public function enable(string $key): ResponseInterface
    {
        $input   = $this->validated(['with_dependencies' => 'permit_empty|bool_like']);
        $enabled = service('moduleService')->enable(
            $this->context()->requireTenantId(),
            $key,
            filter_var($input['with_dependencies'] ?? false, FILTER_VALIDATE_BOOLEAN),
        );

        return $this->ok(['enabled' => $enabled], 'Module enabled.');
    }

    public function disable(string $key): ResponseInterface
    {
        $input    = $this->validated(['cascade' => 'permit_empty|bool_like']);
        $disabled = service('moduleService')->disable(
            $this->context()->requireTenantId(),
            $key,
            filter_var($input['cascade'] ?? false, FILTER_VALIDATE_BOOLEAN),
        );

        return $this->ok(['disabled' => $disabled], 'Module disabled.');
    }

    public function configure(string $key): ResponseInterface
    {
        $input = $this->validated(['configuration' => 'required|is_array_value']);

        return $this->ok(
            service('moduleService')->updateConfiguration($this->context()->requireTenantId(), $key, $input['configuration']),
            'Configuration saved.',
        );
    }
}
