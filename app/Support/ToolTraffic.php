<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Only these short codes can enter the session or the daily counters. */
final class ToolTraffic
{
    public const CHANNELS = [
        'whatsapp' => 'WhatsApp', 'facebook' => 'Facebook', 'instagram' => 'Instagram',
        'linkedin' => 'LinkedIn', 'tiktok' => 'TikTok', 'youtube' => 'YouTube',
        'messenger' => 'Messenger', 'telegram' => 'Telegram', 'x' => 'X',
        'email' => 'E-mail', 'newsletter' => 'Newsletter', 'sms' => 'SMS',
        'qr' => 'QR code', 'google' => 'Google', 'bing' => 'Bing',
        'duckduckgo' => 'DuckDuckGo', 'chatgpt' => 'ChatGPT', 'gemini' => 'Gemini',
        'perplexity' => 'Perplexity', 'claude' => 'Claude', 'copilot' => 'Copilot',
        'pagesjaunes' => 'PagesJaunes', 'pepitestech' => 'Les Pépites Tech',
        'jaimelesstartups' => 'J’aime les startups', 'maddyness' => 'Maddyness',
        'outremers360' => 'Outremers360',
    ];

    private const SHARES = ['copie' => 'Lien copié', 'partage' => 'Partage depuis l’appareil'];
    private const REFERRERS = [
        'gemini' => ['gemini.google.com'], 'perplexity' => ['perplexity.ai'],
        'claude' => ['claude.ai'], 'copilot' => ['copilot.microsoft.com'],
        'google' => ['google.com', 'google.fr', 'google.be', 'google.ch', 'google.ca', 'google.yt'],
        'bing' => ['bing.com'], 'whatsapp' => ['whatsapp.com', 'wa.me'],
        'facebook' => ['facebook.com', 'fb.com'], 'instagram' => ['instagram.com'],
        'linkedin' => ['linkedin.com', 'lnkd.in'], 'tiktok' => ['tiktok.com'],
        'youtube' => ['youtube.com', 'youtu.be'], 'messenger' => ['messenger.com'],
        'telegram' => ['telegram.org', 't.me'], 'x' => ['x.com', 'twitter.com', 't.co'],
        'chatgpt' => ['chatgpt.com', 'chat.openai.com'], 'duckduckgo' => ['duckduckgo.com'],
        'pagesjaunes' => ['pagesjaunes.fr'], 'pepitestech' => ['lespepitestech.com'],
        'jaimelesstartups' => ['jaimelesstartups.fr'], 'maddyness' => ['maddyness.com'],
        'outremers360' => ['outremers360.com'],
    ];

    /** Classify the public landing request before its URL or referrer can reach the beacon. */
    public static function origin(Request $request): string
    {
        $via = $request->query('via');
        if (is_string($via) && isset(self::CHANNELS[$via])) {
            return 'link_'.$via;
        }
        // A copy or native share does not name a destination. Prefer an
        // observed referrer on that link when the receiving app supplies it.
        $shared = is_string($via) && isset(self::SHARES[$via]);
        $utm = $request->query('utm_source');
        if (is_string($utm) && trim($utm) !== '') {
            $source = strtolower(trim($utm));
            $source = ['chatgpt.com' => 'chatgpt', 'perplexity.ai' => 'perplexity',
                'gemini.google.com' => 'gemini', 'claude.ai' => 'claude', 'copilot.microsoft.com' => 'copilot',
                'fb' => 'facebook', 'ig' => 'instagram', 'wa' => 'whatsapp',
                'mail' => 'email', 'twitter' => 'x', 'qr_code' => 'qr'][$source] ?? $source;

            return 'utm_'.(isset(self::CHANNELS[$source]) ? $source : 'other');
        }
        if ($request->filled('gclid')) {
            return $shared ? 'shared_google' : 'utm_google';
        }
        if ($request->filled('fbclid')) {
            return $shared ? 'shared_facebook' : 'utm_facebook';
        }
        $url = (string) $request->header('referer');
        if (! preg_match('~^https?://~i', $url) || ! ($host = parse_url($url, PHP_URL_HOST))) {
            return $shared ? 'link_'.$via : 'direct';
        }
        $host = strtolower(rtrim($host, '.'));
        if ($host === $request->getHost() || in_array($host, ['www.prokejem.fr', 'prokejem.fr'], true)) {
            return $shared ? 'link_'.$via : 'internal';
        }
        foreach (self::REFERRERS as $name => $domains) {
            foreach ($domains as $domain) {
                if ($host === $domain || Str::endsWith($host, '.'.$domain)) {
                    return ($shared ? 'shared_' : 'ref_').$name;
                }
            }
        }

        return $shared ? 'link_'.$via : 'external';
    }

    public static function sources(): array
    {
        $sources = [
            'direct' => ['Accès direct ou inconnu', 'Aucune provenance transmise'],
            'internal' => ['Prokejem', 'Navigation interne'],
            'external' => ['Autre site', 'Site d’origine'],
            'utm_other' => ['Autre campagne', 'Lien marqué'],
        ];
        foreach (self::CHANNELS + self::SHARES as $code => $name) {
            $sources['link_'.$code] = [$name, 'Lien de partage'];
        }
        foreach (self::CHANNELS as $code => $name) {
            $sources['utm_'.$code] = [$name, 'Lien marqué'];
        }
        foreach (self::REFERRERS as $code => $_) {
            $label = self::CHANNELS[$code];
            $sources['ref_'.$code] = [$label, 'Site d’origine'];
            $sources['shared_'.$code] = [$label, 'Lien partagé · Origine détectée'];
        }

        return $sources;
    }
}
