<?php

namespace App\Core\Exceptions;

class ModuleDisabledException extends ApiException
{
    protected int $status = 403;
    protected string $errorCode = 'MODULE_DISABLED';
}
