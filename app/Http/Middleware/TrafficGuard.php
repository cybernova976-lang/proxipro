<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Fast per-instance limits before cookies, sessions and routing. Fixed number of
 * short-lived buckets so hostile paths / addresses cannot fill the database.
 */
final class TrafficGuard
{
    private const WINDOW = 30;

    private const GENERAL = 240;

    private const AUTH = 30;

    public static function marker(): string
    {
        return storage_path('framework/cache/traffic-peak');
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (! config('admin.guard_traffic', app()->isProduction()) || $request->is('up')) {
            return $next($request);
        }

        // Only Railway's edge can supply the client IP here. Ignore arbitrary forwarded chains.
        $ip = config('admin.railway_edge') ? $request->header('X-Real-IP') : null;
        if (! filter_var($ip, FILTER_VALIDATE_IP)) {
            $ip = (string) $request->server('REMOTE_ADDR');
        }
        $bytes = filter_var($ip, FILTER_VALIDATE_IP) ? inet_pton($ip) : '';
        $key = hash_hmac('sha256', substr($bytes, 0, 8), config('app.key'));
        $auth = ! $request->isMethodSafe() && $request->is('login', 'register', 'password/*', 'securite/verification', 'securite/cle/*', 'verification/*');
        $now = now()->timestamp;
        if (! $this->allow($key, $auth, $now)) {
            $headers = ['Retry-After' => self::WINDOW - $now % self::WINDOW, 'Cache-Control' => 'no-store'];
            $message = 'Trop de requêtes. Patientez quelques secondes avant de réessayer.';

            return $request->expectsJson()
                ? response()->json(['message' => $message], 429, $headers)
                : response($message, 429, $headers);
        }
        if (preg_match('~(?:^|/)(?:\.git|\.env(?:\.[^/]*)?|wp-login\.php|xmlrpc\.php|wp-admin|phpmyadmin)(?:/|$)~i', $request->decodedPath())) {
            return response('', 404);
        }

        return $next($request);
    }

    private function allow(string $key, bool $auth, int $now): bool
    {
        $path = storage_path('framework/cache/traffic-'.substr($key, 0, 2));
        $handle = @fopen($path, 'c+');
        if (! $handle) {
            // The shared account and route limits still apply when local storage is unavailable.
            return true;
        }
        try {
            if (! flock($handle, LOCK_EX)) {
                return true;
            }
            $window = intdiv($now, self::WINDOW);
            $data = json_decode(stream_get_contents($handle, 32768), true);
            $counts = ($data[0] ?? null) === $window ? $data[1] : [];
            if (! isset($counts[$key]) && count($counts) >= 256) {
                return false;
            }
            [$all, $sensitive] = $counts[$key] ?? [0, 0];
            if ($all >= self::GENERAL * 2 || ($auth && $sensitive >= self::AUTH * 2)) {
                return false;
            }
            $all++;
            $sensitive += (int) $auth;
            if ($all === self::GENERAL * 2 || $sensitive === self::AUTH * 2 && $auth) {
                @touch(self::marker());
            }
            $counts[$key] = [$all, $sensitive];
            rewind($handle);
            ftruncate($handle, 0);
            fwrite($handle, json_encode([$window, $counts]));
            fflush($handle);

            return $all <= self::GENERAL && (! $auth || $sensitive <= self::AUTH);
        } finally {
            fclose($handle);
        }
    }
}
