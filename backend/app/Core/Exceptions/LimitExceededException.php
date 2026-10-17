<?php

namespace App\Core\Exceptions;

class LimitExceededException extends ApiException
{
    protected int $status = 403;
    protected string $errorCode = 'PLAN_LIMIT_EXCEEDED';
}
