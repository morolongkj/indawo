<?php

namespace App\Core\Exceptions;

class TenantInactiveException extends ApiException
{
    protected int $status = 403;
    protected string $errorCode = 'TENANT_INACTIVE';
}
