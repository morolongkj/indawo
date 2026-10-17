<?php

namespace Tests\Support\Modules;

use App\Core\Http\ApiController;
use CodeIgniter\HTTP\ResponseInterface;

final class PingController extends ApiController
{
    public function alpha(): ResponseInterface
    {
        return $this->ok(['module' => 'test_alpha', 'tenant' => $this->context()->tenantId()]);
    }

    public function beta(): ResponseInterface
    {
        return $this->ok(['module' => 'test_beta', 'tenant' => $this->context()->tenantId()]);
    }
}
