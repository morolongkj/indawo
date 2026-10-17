<?php

namespace App\Core\Filters;

use App\Core\Exceptions\TooManyRequestsException;
use CodeIgniter\HTTP\RequestInterface;
use Config\Indawo;

/**
 * Per-IP token-bucket rate limiting backed by the configured cache (file
 * cache works on shared hosting). Buckets are configured in Config\Indawo.
 *
 *   'filter' => 'throttle:auth'
 */
final class ThrottleFilter extends ApiFilter
{
    protected function check(RequestInterface $request, ?array $arguments): void
    {
        $bucket = $arguments[0] ?? 'api';
        $limits = config(Indawo::class)->rateLimits;
        [$capacity, $seconds] = $limits[$bucket] ?? $limits['api'];

        if ($capacity <= 0) {
            return;
        }

        $key = 'throttle_' . $bucket . '_' . md5((string) $request->getIPAddress());
        if (service('throttler')->check($key, $capacity, $seconds) === false) {
            throw new TooManyRequestsException('Too many requests. Please slow down and try again shortly.');
        }
    }
}
