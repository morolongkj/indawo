<?php

namespace App\Core\Exceptions;

class ConflictException extends ApiException
{
    protected int $status = 409;
    protected string $errorCode = 'CONFLICT';
}
