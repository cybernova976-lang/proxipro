<?php

namespace App\Http\Middleware;

use App\Services\PrincipalDevices;
use App\Services\PrincipalFactor;
use App\Services\PrincipalNotices;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

final class ProtectPrincipal
{
    public function handle(Request $request, Closure $next): Response
    {
        $request->attributes->set('principal.http', true);
        $user = $request->user();
        if (PrincipalFactor::appliesTo($user) && ! $request->routeIs('principal.report', 'principal.block')) {
            if (! $user->is_active || ! $user->email_verified_at || ! PrincipalDevices::valid($request, $user)) {
                Auth::logoutCurrentDevice();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
                $message = 'Pour protéger votre administration, reconnectez-vous depuis cet appareil.';

                return $request->expectsJson()
                    ? response()->json(['message' => $message], 401)
                    : redirect()->route('login')->with('error', $message);
            }
            if ($request->routeIs('logout')) {
                PrincipalDevices::close($user, $request->session()->get(PrincipalDevices::SESSION.'.id'));
            }
            if (! $request->isMethodSafe()) {
                abort_if($request->routeIs('settings.delete-account'), 403, 'Le compte principal est protégé.');
                $contacts = $request->routeIs('profile.update', 'pro.profile.update', '*update-profile-fields')
                    && collect(['phone', 'email', 'country'])->contains(fn ($key) => $request->has($key)
                        && (! is_scalar($request->input($key)) || (string) $request->input($key) !== (string) $user->{$key})
                        && $request->input($key) !== $user->{$key});
                $alerts = $request->routeIs('admin.security-activity.notifications')
                    && in_array($request->input('action'), ['save', 'verify'], true);
                if ($alerts || $contacts || $request->routeIs('settings.password')) {
                    if ($alerts || $contacts) {
                        PrincipalNotices::warn($user, $alerts ? 'alert_change' : 'contact');
                    }
                    $body = $request->isJson() ? $request->json() : $request->request;
                    $factor = $body->get('factor');
                    $password = $body->get('security_password');
                    $body->remove('factor');
                    $body->remove('security_password');
                    if (PrincipalFactor::enabled($user)) {
                        PrincipalFactor::confirm($user, $factor);
                    } elseif (! $request->routeIs('settings.password')) {
                        PrincipalFactor::confirmPassword($user, $password);
                    }
                    $request->attributes->set('principal.confirmed', $user->id);
                }
            }
        }
        $response = $next($request);
        if ($request->routeIs('principal.*')) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
            $policy = "default-src 'none'; style-src 'self'; img-src 'self' data:; form-action 'self'; base-uri 'none'; frame-ancestors 'none'";
            if ($request->routeIs('principal.devices', 'principal.challenge')) {
                $policy .= "; script-src 'self'; connect-src 'self'";
            }
            $response->headers->set('Content-Security-Policy', $policy);
        }

        return $response;
    }
}
