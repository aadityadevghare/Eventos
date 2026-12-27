<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;

/**
 * RateLimitFilter
 * Enforces IP-scoped request throttling on sensitive authentication, OTP, and AI endpoints.
 */
class RateLimitFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        if (ENVIRONMENT === 'testing') {
            return null;
        }

        $limit   = isset($arguments[0]) && is_numeric($arguments[0]) ? max(1, (int) $arguments[0]) : 30;
        $seconds = isset($arguments[1]) && is_numeric($arguments[1]) ? max(1, (int) $arguments[1]) : 60;
        $path    = trim((string) service('uri')->getPath(), '/');
        $bucket  = md5($request->getIPAddress() . '|' . $path);

        $throttler = Services::throttler();
        if (! $throttler->check($bucket, $limit, $seconds)) {
            $retryAfter = max(1, $throttler->getTokenTime());

            if ($request->isAJAX() || str_contains($request->getHeaderLine('Accept'), 'application/json')) {
                return Services::response()
                    ->setStatusCode(429)
                    ->setHeader('Retry-After', (string) $retryAfter)
                    ->setJSON([
                        'ok'    => false,
                        'error' => "Too many requests. Please wait {$retryAfter} seconds before trying again.",
                    ]);
            }

            return redirect()->back()->with('error', "Too many requests detected. Please wait {$retryAfter} seconds and try again.");
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}
