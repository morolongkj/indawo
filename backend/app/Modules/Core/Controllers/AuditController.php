<?php

namespace App\Modules\Core\Controllers;

use App\Core\Http\ApiController;
use CodeIgniter\HTTP\ResponseInterface;

final class AuditController extends ApiController
{
    public function index(): ResponseInterface
    {
        $filters = array_intersect_key($this->request->getGet() ?? [], array_flip(['action', 'entity', 'entity_id', 'user_id', 'from', 'to']));

        return $this->paginated(service('audit')->paginateForTenant(
            $this->context()->requireTenantId(),
            $this->listParams(50),
            $filters,
        ));
    }
}
