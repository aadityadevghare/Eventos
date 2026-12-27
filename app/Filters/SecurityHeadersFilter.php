<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * SecurityHeadersFilter
 * Enforces protective HTTP headers, strips server/PHP version leakage,
 * trims HTML developer comments from rendered output, and guards private caches.
 */
class SecurityHeadersFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        if (function_exists('header_remove')) {
            @header_remove('X-Powered-By');
        }
        $response->removeHeader('X-Powered-By');
        $response->removeHeader('Server');

        $response->setHeader('X-Content-Type-Options', 'nosniff');
        $response->setHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->setHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->setHeader('Permissions-Policy', 'camera=(self), microphone=(self), display-capture=(self), geolocation=(), usb=()');
        $response->setHeader('Cross-Origin-Opener-Policy', 'same-origin-allow-popups');
        $response->setHeader('Cross-Origin-Resource-Policy', 'same-origin');
        $response->setHeader('X-XSS-Protection', '1; mode=block');

        $path = trim((string) service('uri')->getPath(), '/');
        $isIndexablePublic = ($path === '' || $path === 'robots.txt' || $path === 'sitemap.xml' || $path === 'llms.txt' || str_starts_with($path, 'verify-certificate'));

        if (! $isIndexablePublic) {
            $response->setHeader('X-Robots-Tag', 'noindex, nofollow, noarchive, nosnippet');
        }

        $isPrivateArea = preg_match('#^(admin|president|teacher|judge|student|core|meetings|laboratories|certificates|passes|expenses|reports|notifications|profile|dashboard|setup|staff-portal-login|super-vault-login)(/|$)#', $path) === 1;
        if ($isPrivateArea) {
            $response->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate, private');
            $response->setHeader('Pragma', 'no-cache');
        }

        // Strip internal HTML section comments outside <script>/<style>/<pre>/<textarea> so page source stays clean
        $ctype  = strtolower($response->getHeaderLine('Content-Type'));
        $body   = $response->getBody();
        $isHtml = ($ctype === '' || str_contains($ctype, 'text/html') || (is_string($body) && str_contains(substr($body, 0, 128), '<!DOCTYPE html>')));
        if ($isHtml && is_string($body) && str_contains($body, '<!--')) {
                $parts = preg_split('/(<(?:script|style|pre|textarea)\b[^>]*>.*?<\/(?:script|style|pre|textarea)>)/is', $body, -1, PREG_SPLIT_DELIM_CAPTURE);
                if (is_array($parts)) {
                    foreach ($parts as $idx => $part) {
                        if ($idx % 2 === 0) {
                            $parts[$idx] = preg_replace('/<!--(?!\[if).*?-->/s', '', $part);
                        }
                    }
                    $response->setBody(implode('', $parts));
                }
        }

        return $response;
    }
}
