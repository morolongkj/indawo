<?php

namespace App\Core\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Base class for all exceptions that should be rendered to API clients.
 * Services throw these; the ApiExceptionHandler converts them into the
 * standard response envelope.
 */
class ApiException extends RuntimeException
{
    protected int $status = 400;
    protected string $errorCode = 'BAD_REQUEST';

    /**
     * @param array<string, mixed>|list<mixed> $errors
     */
    public function __construct(
        string $message = '',
        protected array $errors = [],
        ?string $errorCode = null,
        ?int $status = null,
        ?Throwable $previous = null,
    ) {
        if ($errorCode !== null) {
            $this->errorCode = $errorCode;
        }
        if ($status !== null) {
            $this->status = $status;
        }

        parent::__construct($message, $this->status, $previous);
    }

    public function getStatus(): int
    {
        return $this->status;
    }

    public function getErrorCode(): string
    {
        return $this->errorCode;
    }

    /**
     * @return array<string, mixed>|list<mixed>
     */
    public function getErrors(): array
    {
        return $this->errors;
    }
}
