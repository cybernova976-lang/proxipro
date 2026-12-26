<?php

namespace App\Support;

use Illuminate\Http\Request;
use Jenssegers\Agent\Agent;

/** Classification for reporting only. A declared agent is never proof of identity. */
final class AutomatedTraffic
{
    public const LABELS = [
        'amazon_search' => 'Amazon · Amzn-SearchBot',
        'amazon' => 'Amazonbot',
        'google' => 'Googlebot',
        'bing' => 'Bingbot',
        'apple' => 'Applebot',
        'duckduckgo' => 'DuckDuckBot',
        'meta' => 'Meta · Facebook',
        'openai' => 'OpenAI',
        'preview' => 'Aperçu de lien',
        'monitor' => 'Contrôle automatique',
        'other' => 'Autre robot détecté',
        'direct' => 'Accès direct non attribué',
    ];

    public static function identify(?string $userAgent): ?string
    {
        if (! $userAgent) {
            return null;
        }
        $ua = strtolower($userAgent);
        $key = match (true) {
            str_contains($ua, 'amzn-searchbot') => 'amazon_search',
            str_contains($ua, 'amazonbot') => 'amazon',
            str_contains($ua, 'googlebot'), str_contains($ua, 'google-inspectiontool'),
                str_contains($ua, 'googleother'), str_contains($ua, 'adsbot-google') => 'google',
            str_contains($ua, 'bingbot'), str_contains($ua, 'bingpreview') => 'bing',
            str_contains($ua, 'applebot') => 'apple',
            str_contains($ua, 'duckduckbot') => 'duckduckgo',
            str_contains($ua, 'facebookexternalhit'), str_contains($ua, 'meta-externalagent') => 'meta',
            str_contains($ua, 'oai-searchbot'), str_contains($ua, 'gptbot'), str_contains($ua, 'chatgpt-user') => 'openai',
            (bool) preg_match('~preview|twitterbot|linkedinbot|slackbot|telegrambot|discordbot|^whatsapp/~', $ua) => 'preview',
            (bool) preg_match('~monitor|\bcurl\b|\bwget\b|python-requests|headless|lighthouse|pingdom|playwright~', $ua) => 'monitor',
            (bool) preg_match('~bot\b|bot[-/]|crawl|spider|slurp|semrush|ahrefs~', $ua) => 'other',
            default => null,
        };
        if ($key !== null) {
            return $key;
        }
        $agent = new Agent;
        $agent->setUserAgent($userAgent);

        return $agent->isRobot() ? 'other' : null;
    }

    public static function forRequest(Request $request): ?string
    {
        if (! $request->attributes->has('pk.agent_key')) {
            $request->attributes->set('pk.agent_key', self::identify($request->userAgent()));
        }

        return $request->attributes->get('pk.agent_key');
    }
}
