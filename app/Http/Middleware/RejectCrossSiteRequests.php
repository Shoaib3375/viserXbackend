<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guards the endpoints that set or read the refresh-token cookie against
 * cross-site request forgery, including "login CSRF" (a hidden form on another
 * website signing the visitor into an attacker's account).
 *
 * Browsers label every request with Sec-Fetch-Site; "cross-site" means a page
 * on another site started it. Requests from the admin frontend are
 * "same-origin" or "same-site". Non-browser clients do not send the header and
 * are not affected. The SameSite=Strict cookie attribute is a second layer.
 */
class RejectCrossSiteRequests
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->headers->get('Sec-Fetch-Site') === 'cross-site') {
            return response()->json(['message' => 'Cross-site requests are not allowed.'], 403);
        }

        return $next($request);
    }
}
