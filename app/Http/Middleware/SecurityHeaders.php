<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Hardening headers for every response of this JSON API.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $headers = $response->headers;

        // Browsers must not guess a different content type, render the JSON as a page,
        // embed it in a frame or send the URL to other sites.
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('X-Frame-Options', 'DENY');
        $headers->set('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'");
        $headers->set('Referrer-Policy', 'no-referrer');

        // Responses carry tokens and catalog data: never keep them in a cache.
        $headers->set('Cache-Control', 'no-store, private');

        // Once a browser has reached the API over HTTPS, it keeps using HTTPS.
        if ($request->isSecure()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        // Do not advertise the PHP version (added by PHP itself when expose_php is on).
        if (! headers_sent()) {
            header_remove('X-Powered-By');
        }

        return $response;
    }
}
