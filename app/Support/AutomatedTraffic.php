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
        'read_aloud' => 'Google Read Aloud',
        'google_other' => 'GoogleOther',
        'google_inspect' => 'Google Inspection',
        'google_ads' => 'Google AdsBot',
        'google_lens' => 'Google Lens',
        'qwant' => 'Qwantbot',
        'linkup' => 'LinkupBot',
        'linkup_user' => 'Linkup-User',
        'directory' => 'CompanyDirectoryBot',
        'shap' => 'ShapBot',
        'meta' => 'Meta · Facebook',
        'meta_agent' => 'Meta External Agent',
        'meta_indexer' => 'Meta-WebIndexer',
        'openai' => 'OpenAI',
        'chatgpt' => 'ChatGPT-User',
        'oai_search' => 'OpenAI · OAI-SearchBot',
        'gpt' => 'OpenAI · GPTBot',
        'ahrefs' => 'AhrefsBot',
        'semrush' => 'SemrushBot',
        'whatsapp' => 'WhatsApp',
        'twitter' => 'Twitterbot',
        'linkedin' => 'LinkedInBot',
        'slack' => 'Slackbot',
        'telegram' => 'TelegramBot',
        'discord' => 'Discordbot',
        'tphotobot' => 'tphotobot',
        'halobot' => 'HaloBot',
        'krakobot' => 'KrakoBot',
        'preview' => 'Aperçu de lien',
        'monitor' => 'Vérification technique du site',
        'internal' => 'Contrôle de Prokejem',
        'other' => 'Robot non identifié',
        'traffic' => 'Protection du site',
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
            str_contains($ua, 'google-read-aloud') => 'read_aloud',
            str_contains($ua, 'google-lens') => 'google_lens',
            str_contains($ua, 'google-inspectiontool') => 'google_inspect',
            str_contains($ua, 'googleother') => 'google_other',
            str_contains($ua, 'adsbot-google') => 'google_ads',
            str_contains($ua, 'googlebot') => 'google',
            str_contains($ua, 'bingbot'), str_contains($ua, 'bingpreview') => 'bing',
            str_contains($ua, 'applebot') => 'apple',
            str_contains($ua, 'duckduckbot') => 'duckduckgo',
            str_contains($ua, 'qwantbot') => 'qwant',
            str_contains($ua, 'companydirectorybot') => 'directory',
            str_contains($ua, 'shapbot') => 'shap',
            str_contains($ua, 'linkupbot') => 'linkup',
            str_contains($ua, 'linkup-user') => 'linkup_user',
            str_contains($ua, 'ahrefsbot') => 'ahrefs',
            str_contains($ua, 'semrushbot') => 'semrush',
            str_contains($ua, 'facebookexternalhit') => 'meta',
            str_contains($ua, 'meta-externalagent') => 'meta_agent',
            str_contains($ua, 'meta-webindexer') => 'meta_indexer',
            str_contains($ua, 'oai-searchbot') => 'oai_search',
            str_contains($ua, 'gptbot') => 'gpt',
            str_contains($ua, 'chatgpt-user') => 'chatgpt',
            str_starts_with($ua, 'whatsapp/') => 'whatsapp',
            str_contains($ua, 'twitterbot') => 'twitter',
            str_contains($ua, 'linkedinbot') => 'linkedin',
            str_contains($ua, 'slackbot') => 'slack',
            str_contains($ua, 'telegrambot') => 'telegram',
            str_contains($ua, 'discordbot') => 'discord',
            str_contains($ua, 'tphotobot') => 'tphotobot',
            str_contains($ua, 'halobot') => 'halobot',
            str_contains($ua, 'krakobot') => 'krakobot',
            str_contains($ua, 'preview') => 'preview',
            str_contains($ua, 'prokejem-deployment-checkbot') => 'monitor',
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
