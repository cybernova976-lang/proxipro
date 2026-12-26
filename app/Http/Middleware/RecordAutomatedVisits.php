<?php

namespace App\Http\Middleware;

use App\Support\AccountSecurityActivity;
use App\Support\AutomatedTraffic;
use App\Support\SiteCheck;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RecordAutomatedVisits
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if (! $request->isMethod('GET') || $request->routeIs('admin.*', 'social.callback')
            || $request->user() || $request->expectsJson()) {
            return $response;
        }
        if ($request->routeIs('social.redirect') && $response->isRedirect()) {
            $area = 'google_start';
        } elseif ($response->isOk() && str_starts_with((string) $response->headers->get('Content-Type'), 'text/html')) {
            $area = match (true) {
                $request->routeIs('login') => 'login_page',
                $request->routeIs('register') => 'signup_page',
                $request->routeIs('tools.*') => 'tools',
                default => 'public_page',
            };
        } else {
            return $response;
        }
        if ($agent = AutomatedTraffic::forRequest($request)) {
            AccountSecurityActivity::visit($area, $agent === 'monitor' && SiteCheck::matches($request) ? 'internal' : $agent);
        }

        return $response;
    }
}
