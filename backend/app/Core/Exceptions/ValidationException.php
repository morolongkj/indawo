<?php

namespace App\Core\Exceptions;

class ValidationException extends ApiException
{
    protected int $status = 422;
    protected string $errorCode = 'VALIDATION_FAILED';
}
