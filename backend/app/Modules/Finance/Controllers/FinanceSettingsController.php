<?php

namespace App\Modules\Finance\Controllers;

use App\Core\Http\ApiController;
use App\Modules\Finance\Services\FinanceSettings;
use CodeIgniter\HTTP\ResponseInterface;

final class FinanceSettingsController extends ApiController
{
    public function show(): ResponseInterface
    {
        return $this->ok(service('moduleService')->configuration($this->context()->requireTenantId(), 'finance'));
    }

    public function update(): ResponseInterface
    {
        return $this->ok(
            service('moduleService')->updateConfiguration($this->context()->requireTenantId(), 'finance', FinanceSettings::normalise($this->input())),
            'Finance settings updated.',
        );
    }
}
