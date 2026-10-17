<?php

namespace App\Core\Exceptions;

class TooManyRequestsException extends ApiException
{
    protected int $status = 429;
    protected string $errorCode = 'TOO_MANY_REQUESTS';
}
