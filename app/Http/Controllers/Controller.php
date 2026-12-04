<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

abstract class Controller
{
    /**
     * Resolve the public base URL (scheme + host) for mobile/API responses.
     * Ensures HTTPS is preserved behind reverse proxies or in production even
     * when X-Forwarded-Proto is stripped or proxy IPs are not yet trusted.
     */
    protected function resolvePublicBaseUrl(Request $request): string
    {
        $baseUrl = rtrim($request->getSchemeAndHttpHost(), '/');
        if (!str_starts_with($baseUrl, 'http://')) {
            return $baseUrl;
        }

        $host = strtolower($request->getHost());
        $isLocalHost = in_array($host, ['localhost', '127.0.0.1', '10.0.2.2', '::1'], true)
            || (
                filter_var($host, FILTER_VALIDATE_IP) !== false
                && filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false
            );

        $forwardedProto = strtolower((string) $request->header('X-Forwarded-Proto', ''));
        $cfVisitor = strtolower((string) $request->header('CF-Visitor', ''));
        $appUrlIsHttps = parse_url((string) config('app.url'), PHP_URL_SCHEME) === 'https';

        if (
            $request->isSecure()
            || $forwardedProto === 'https'
            || str_contains($cfVisitor, '"https"')
            || (!$isLocalHost && (app()->environment('production') || $appUrlIsHttps))
        ) {
            return 'https://' . substr($baseUrl, 7);
        }

        return $baseUrl;
    }
}
