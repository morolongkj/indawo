<?php

namespace App\Platform\Controllers;

use CodeIgniter\HTTP\ResponseInterface;

final class AuditController extends PlatformController
{
    public function index(): ResponseInterface
    {
        $filters = array_intersect_key($this->request->getGet() ?? [], array_flip(['tenant_id', 'action', 'entity', 'entity_id', 'user_id', 'actor_type', 'from', 'to']));

        return $this->paginated(service('audit')->paginate($filters, $this->listParams(50)));
    }
}
