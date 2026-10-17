<?php

namespace App\Core\Exceptions;

class ForbiddenException extends ApiException
{
    protected int $status = 403;
    protected string $errorCode = 'FORBIDDEN';
}
