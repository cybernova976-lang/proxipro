<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpFoundation\IpUtils;
use Throwable;

/**
 * Compare locally with published networks, never look up a visitor on a third-party service.
 * These results are for reporting only. No robot is exempt from access checks or limits.
 */
final class RobotOrigins
{
    public const SOURCES = [
        'google' => 'https://developers.google.com/static/crawling/ipranges/common-crawlers.json',
        'google_ads' => 'https://developers.google.com/static/crawling/ipranges/special-crawlers.json',
        'read_aloud' => 'https://developers.google.com/static/crawling/ipranges/user-triggered-fetchers-google.json',
        'bing' => 'https://www.bing.com/toolbox/bingbot.json',
        'amazon_search' => 'https://amzndevresources.com/amazonbot/searchbot-ip-addresses.json',
        'amazon' => 'https://amzndevresources.com/amazonbot/amazonbot-ip-addresses.json',
        'oai_search' => 'https://openai.com/searchbot.json',
        'gpt' => 'https://openai.com/gptbot.json',
        'chatgpt' => 'https://openai.com/chatgpt-user.json',
        'linkup' => 'https://www.linkup.so/linkupbot-ips.txt',
        'linkup_user' => 'https://www.linkup.so/linkup-user-ips.txt',
        'apple' => 'https://search.developer.apple.com/applebot.json',
        'duckduckgo' => 'https://duckduckgo.com/duckduckbot.json',
        'qwant' => 'https://help.qwant.com/hc/article_attachments/51147492481937',
        'meta_indexer' => 'https://stat.ripe.net/data/announced-prefixes/data.json?resource=AS32934',
    ];

    private const MAX_BYTES = 524288;

    public static function check(string $agent, Request $request): string
    {
        $provider = match ($agent) {
            'google_inspect', 'google_other' => 'google',
            'google_lens' => 'read_aloud',
            'meta', 'meta_agent' => 'meta_indexer',
            default => $agent,
        };
        if (! isset(self::SOURCES[$provider])) {
            return 'declared';
        }

        // Match the edge policy used by TrafficGuard. Do not trust a forwarded chain.
        $ip = config('admin.railway_edge') ? $request->header('X-Real-IP') : $request->server('REMOTE_ADDR');
        // Reserved and documentation addresses are not evidence of impersonation.
        // PHP versions do not all classify special IPv6 ranges the same way.
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE)
            || IpUtils::checkIp($ip, IpUtils::PRIVATE_SUBNETS)) {
            return 'unavailable';
        }
        try {
            $ranges = Cache::store('database')->get('robots:networks:'.$provider);
            if (! $ranges) {
                return 'unavailable';
            }

            if (IpUtils::checkIp($ip, $ranges)) {
                return 'verified';
            }

            // Meta may also use intermediaries. Routes for AS32934 are positive evidence only.
            return $provider === 'meta_indexer' ? 'declared' : 'mismatch';
        } catch (Throwable) {
            return 'unavailable';
        }
    }

    /** Only the scheduled task downloads lists. A failed refresh never overwrites a usable copy. */
    public static function refresh(string $provider): int
    {
        $url = self::SOURCES[$provider];
        $response = Http::acceptJson()->connectTimeout(3)->timeout(9)->withoutRedirecting()
            ->withOptions(['progress' => static function ($total, $received) {
                if (max($received, $total) > self::MAX_BYTES) {
                    throw new \LengthException('Liste trop volumineuse.');
                }
            }])->get($url);
        if (! $response->ok() || strlen($response->body()) > self::MAX_BYTES) {
            throw new \UnexpectedValueException('Liste indisponible.');
        }
        $items = match (true) {
            $provider === 'meta_indexer' => self::metaNetworks($response->json('data')),
            str_ends_with($url, '.txt') => array_map(static fn ($ip) => [str_contains($ip, ':') ? 'ipv6Prefix' : 'ipv4Prefix' => $ip],
                preg_split('/\s+/', trim($response->body()))),
            default => $response->json('prefixes'),
        };
        if (! is_array($items) || ! array_is_list($items) || ! $items || count($items) > 5000) {
            throw new \UnexpectedValueException('Liste invalide.');
        }

        $ranges = [];
        foreach ($items as $item) {
            $v4 = isset($item['ipv4Prefix']);
            $prefix = $v4 ? $item['ipv4Prefix'] : ($item['ipv6Prefix'] ?? '');
            // Some publishers (Amazon) provide individual addresses instead of networks.
            [$ip, $bits] = array_pad(explode('/', $prefix, 2), 2, null);
            if (! filter_var($ip, FILTER_VALIDATE_IP, $v4 ? FILTER_FLAG_IPV4 : FILTER_FLAG_IPV6)
                || ($bits !== null && (! ctype_digit($bits) || (int) $bits < ($v4 ? 8 : 24)
                    || (int) $bits > ($v4 ? 32 : 128)))) {
                throw new \UnexpectedValueException('Préfixe invalide.');
            }
            $ranges[] = $prefix;
        }
        if (! Cache::store('database')->put('robots:networks:'.$provider, $ranges, now()->addHours(48))) {
            throw new \RuntimeException('Stockage indisponible.');
        }

        return count($ranges);
    }

    private static function metaNetworks(?array $data): array
    {
        // RIPEstat also includes routes that were withdrawn during the reporting period.
        $end = $data['query_endtime'] ?? null;
        if ((string) ($data['resource'] ?? '') !== '32934' || ! is_string($end) || ! $end
            || ! is_array($data['prefixes'] ?? null)) {
            throw new \UnexpectedValueException('Réseau Meta indisponible.');
        }
        $items = [];
        foreach ($data['prefixes'] as $entry) {
            if (in_array($end, array_column($entry['timelines'], 'endtime'), true)) {
                $prefix = $entry['prefix'];
                $items[] = [str_contains($prefix, ':') ? 'ipv6Prefix' : 'ipv4Prefix' => $prefix];
            }
        }

        return $items;
    }
}
