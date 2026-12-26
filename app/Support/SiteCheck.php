<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/** Single-use proof for one anonymous GET. Does not grant access or bypass TrafficGuard. */
final class SiteCheck
{
    private const HEADER = 'X-Prokejem-Check';
    private const AGENT = 'Prokejem-Monitor/1.0';

    public static function deployment(): ?string
    {
        // Railpack caches Laravel's configuration before Railway assigns the running deployment.
        if (! app()->isProduction() || getenv('RAILWAY_ENVIRONMENT_NAME') !== 'production'
            || getenv('RAILWAY_SERVICE_NAME') !== 'web') {
            return null;
        }

        return getenv('RAILWAY_DEPLOYMENT_ID') ?: null;
    }

    public static function due(): bool
    {
        $deployment = self::deployment();

        return $deployment !== null
            && Cache::store('database')->add('robot-check:deployment:'.$deployment, true, now()->addDays(30));
    }

    private static function key(string $ticket): string
    {
        return 'site-check:'.hash('sha256', $ticket);
    }

    public static function run(): bool
    {
        $cache = Cache::store('database');
        $ticket = Str::random(48);
        $key = self::key($ticket);
        if (! $cache->put($key, self::deployment() ?? 'manual', 60)) {
            return false;
        }
        try {
            $response = Http::withUserAgent(self::AGENT)->withHeaders([self::HEADER => $ticket])
                ->withoutRedirecting()->connectTimeout(4)->timeout(12)->get('https://www.prokejem.fr/login');

            return $response->ok() && $cache->has($key.':used');
        } catch (Throwable) {
            return false;
        } finally {
            $cache->forget($key);
        }
    }

    public static function matches(Request $request): bool
    {
        if (! $request->isMethod('GET') || ! $request->routeIs('login') || $request->userAgent() !== self::AGENT) {
            return false;
        }
        $ticket = $request->header(self::HEADER);
        if (! is_string($ticket) || ! preg_match('/^[A-Za-z0-9]{48}$/D', $ticket)) {
            return false;
        }
        $key = self::key($ticket);
        try {
            $cache = Cache::store('database');

            return $cache->get($key) === (self::deployment() ?? 'manual')
                && $cache->add($key.':used', true, 90);
        } catch (Throwable) {
            return false;
        }
    }
}
