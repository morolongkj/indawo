<?php

namespace App\Modules\Core\Controllers;

use App\Core\Http\ApiController;
use App\Modules\Core\Services\DashboardService;
use CodeIgniter\HTTP\ResponseInterface;

final class DashboardController extends ApiController
{
    public function index(): ResponseInterface
    {
        $service = new DashboardService($this->context(), service('moduleService'), service('permissionService'));

        return $this->ok(['cards' => $service->cards()]);
    }
}
