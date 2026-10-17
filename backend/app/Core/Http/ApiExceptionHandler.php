<?php

namespace App\Core\Http;

use CodeIgniter\Debug\BaseExceptionHandler;
use CodeIgniter\Debug\ExceptionHandlerInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Throwable;

/**
 * Global exception handler for /api/* requests (registered in
 * Config\Exceptions). Last line of defence: anything not already handled by
 * ApiController::_remap is rendered in the standard envelope, with no stack
 * traces outside development.
 */
final class ApiExceptionHandler extends BaseExceptionHandler implements ExceptionHandlerInterface
{
    public function handle(
        Throwable $exception,
        RequestInterface $request,
        ResponseInterface $response,
        int $statusCode,
        int $exitCode,
    ): void {
        ApiErrorResponse::apply($exception, $response)->send();
    }
}
