<?php

namespace App\Core\Exceptions;

class NotFoundException extends ApiException
{
    protected int $status = 404;
    protected string $errorCode = 'NOT_FOUND';
}
