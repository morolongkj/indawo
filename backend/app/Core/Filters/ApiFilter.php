<?php

namespace App\Core\Filters;

use App\Core\Exceptions\ApiException;
use App\Core\Http\ApiErrorResponse;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Base for API filters: subclasses implement check() and simply throw
 * ApiExceptions; they are converted into the standard error response.
 */
abstract class ApiFilter implements FilterInterface
{
    abstract protected function check(RequestInterface $request, ?array $arguments): void;

    public function before(RequestInterface $request, $arguments = null)
    {
        if (strtoupper($request->getMethod()) === 'OPTIONS') {
            return null; // CORS preflight
        }

        try {
            $this->check($request, $arguments);
        } catch (ApiException $e) {
            return ApiErrorResponse::apply($e, service('response'));
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }

    protected function bearerToken(RequestInterface $request): ?string
    {
        $header = $request->getHeaderLine('Authorization');
        if (preg_match('/^Bearer\s+(\S+)$/i', $header, $m) === 1) {
            return $m[1];
        }

        return null;
    }
}
