<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('Referrer-Policy', $request->routeIs('pro.einvoices.partner.*')
            ? 'no-referrer' : 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(self), payment=(self)');

        // Authentication pages must remain crawlable so engines can read noindex.
        // Use a response header as some account pages have a standalone layout.
        if ($request->routeIs('login', 'register', 'password.*', 'verification.*', 'auth.*', 'social.*')) {
            $response->headers->set('X-Robots-Tag', 'noindex, follow');
        } elseif (in_array('auth', $request->route()?->gatherMiddleware() ?? [], true)) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        if ($request->isSecure() && app()->environment('production')) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }
}
