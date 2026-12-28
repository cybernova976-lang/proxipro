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
        $response->headers->set('Referrer-Policy', $request->routeIs('pro.einvoices.partner.*', 'auth.publisher.*', 'auth.pilot.*')
            ? 'no-referrer' : 'strict-origin-when-cross-origin');
        if ($request->routeIs('auth.publisher.*', 'auth.pilot.*')) {
            // This invitation never needs a script, including analytics injected by the CDN.
            $response->headers->set('Content-Security-Policy', "default-src 'none'; script-src 'none'; style-src 'unsafe-inline'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
            $response->headers->set('X-Frame-Options', 'DENY');
            $response->headers->set('Cache-Control', 'private, no-store, no-transform');
        }
        $camera = $request->routeIs('tools.scanner') ? '(self)' : '()';
        $response->headers->set('Permissions-Policy', "camera={$camera}, microphone=(), geolocation=(self), payment=(self)");

        // Authentication pages must remain crawlable so engines can read noindex.
        // Use a response header as some account pages have a standalone layout.
        if ($request->routeIs('login', 'register', 'password.*', 'verification.*', 'auth.*', 'social.*')) {
            $response->headers->set('X-Robots-Tag', 'noindex, follow');
        } elseif (in_array('auth', $request->route()?->gatherMiddleware() ?? [], true)) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        if ($request->routeIs('principal.*', 'password.reset', 'password.update')) {
            $response->headers->set('Referrer-Policy', 'no-referrer');
            $response->headers->set('X-Frame-Options', 'DENY');
            $response->headers->set('Cache-Control', 'private, no-store, max-age=0');
        }
        if ($request->isSecure() && app()->environment('production')) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }
}
