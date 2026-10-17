<?php

namespace App\Core\Exceptions;

class UnauthorizedException extends ApiException
{
    protected int $status = 401;
    protected string $errorCode = 'UNAUTHENTICATED';
}
