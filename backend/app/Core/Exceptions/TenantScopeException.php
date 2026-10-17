<?php

namespace App\Core\Exceptions;

class TenantScopeException extends ApiException
{
    protected int $status = 500;
    protected string $errorCode = 'TENANT_SCOPE_VIOLATION';
}
