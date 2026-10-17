<?php

namespace App\Core\Http;

use App\Core\Exceptions\ApiException;
use CodeIgniter\Exceptions\HTTPExceptionInterface;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\ResponseInterface;
use Throwable;

/**
 * Converts any throwable into the standard error envelope. Shared by the
 * controller dispatcher, filters and the global exception handler so every
 * error looks the same to clients.
 */
final class ApiErrorResponse
{
    public static function apply(Throwable $e, ResponseInterface $response): ResponseInterface
    {
        [$status, $code, $message, $errors] = self::describe($e);

        if ($status >= 500) {
            log_message('error', '[{code}] {message} in {file}:{line}', [
                'code'    => $code,
                'message' => $e->getMessage(),
                'file'    => $e->getFile(),
                'line'    => $e->getLine(),
            ]);
        }

        $body = [
            'success' => false,
            'message' => $message,
            'data'    => null,
            'errors'  => $errors,
            'code'    => $code,
        ];

        if ($status >= 500 && ENVIRONMENT === 'development') {
            $body['debug'] = [
                'exception' => $e::class,
                'message'   => $e->getMessage(),
                'file'      => $e->getFile() . ':' . $e->getLine(),
            ];
        }

        return $response->setStatusCode($status)->setJSON($body);
    }

    /**
     * @return array{int, string, string, array}
     */
    public static function describe(Throwable $e): array
    {
        if ($e instanceof ApiException) {
            return [$e->getStatus(), $e->getErrorCode(), $e->getMessage() ?: 'Request failed.', $e->getErrors()];
        }

        if ($e instanceof PageNotFoundException) {
            return [404, 'NOT_FOUND', 'Resource not found.', []];
        }

        $code = $e->getCode();
        if ($e instanceof HTTPExceptionInterface && is_int($code) && $code >= 400 && $code < 500) {
            return [$code, 'HTTP_' . $code, $e->getMessage(), []];
        }

        return [500, 'SERVER_ERROR', 'An unexpected error occurred.', []];
    }
}
