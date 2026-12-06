<?php

namespace App\Http\Middleware;

use App\Support\AdminAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AdminMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user) {
            return redirect()->route('login');
        }

        $route = $request->route()->getName();
        if (! AdminAccess::allows($user, $route)) {
            if ($route === 'admin.dashboard' && ($home = AdminAccess::home($user))) {
                return redirect()->route($home);
            }
            abort(403, 'Vous ne disposez pas du droit nécessaire.');
        }

        return $next($request);
    }
}
