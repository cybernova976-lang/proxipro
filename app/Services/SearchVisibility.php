<?php

namespace App\Services;

use App\Models\CampaignDailyMetric;
use App\Support\ToolCatalog;
use App\Support\ToolTraffic;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class SearchVisibility
{
    public const EVENT = 'visibility_entry';

    public const FAMILIES = [
        'brand' => 'Marque et présentation',
        'trades' => 'Métiers et prestataires',
        'services' => 'Services et annonces',
        'tools' => 'Prokejem Outils',
    ];

    public const CHANNELS = [
        'search' => 'Moteurs de recherche', 'ai' => 'Assistants IA',
        'social' => 'Réseaux et partages', 'editorial' => 'Presse et annuaires',
    ];

    /** Only allowlisted codes, never a search query, account, referrer URL or user input. */
    public static function referral(Request $request): ?array
    {
        $route = (string) $request->route()?->getName();
        $family = match ($route) {
            'homepage', 'about', 'press', 'contact.index', 'legal.mentions' => 'brand',
            'providers.index', 'profile.public', 'services.trade', 'public.provider-offers' => 'trades',
            'services.index', 'services.category', 'services.city', 'ads.index', 'ads.show',
            'guides.index', 'guides.show', 'demand.create' => 'services',
            default => str_starts_with($route, 'tools.') && isset(ToolCatalog::PAGES[substr($route, 6)]) ? 'tools' : null,
        };
        if (! $family || $request->hasAny(['gclid', 'msclkid', 'gbraid', 'wbraid'])) {
            return null;
        }
        $medium = $request->query('utm_medium', '');
        if (! is_string($medium) || ! in_array(strtolower(trim($medium)), ['', 'organic', 'social', 'referral', 'print', 'share', 'directory', 'press'], true)) {
            return null;
        }

        $origin = ToolTraffic::origin($request);
        $source = Str::after($origin, '_');
        if (! isset(ToolTraffic::CHANNELS[$source])) {
            return null;
        }

        $channel = match ($source) {
            // A Google campaign or share label is not evidence of a search.
            'google', 'bing', 'duckduckgo' => str_starts_with($origin, 'ref_') ? 'search' : null,
            'chatgpt', 'claude', 'copilot', 'perplexity', 'gemini' => 'ai',
            'pagesjaunes', 'pepitestech', 'jaimelesstartups', 'maddyness', 'outremers360' => 'editorial',
            default => 'social',
        };

        return $channel ? ['source' => $source, 'medium' => $channel, 'campaign' => $family, 'term' => $route] : null;
    }

    /** Aggregate only the two comparable intervals, including a partial day today. */
    public static function report(CarbonInterface $start, CarbonInterface $end, CarbonInterface $previous): array
    {
        $rows = CampaignDailyMetric::query()->where('event_name', self::EVENT)
            ->where('metric_date', '>=', $previous->toDateString())
            ->where('metric_date', '<', $end->copy()->addDay()->toDateString())
            ->where('count', '>', 0)
            ->selectRaw('source, medium, campaign, SUM(count) AS total, SUM(CASE WHEN metric_date >= ? THEN count ELSE 0 END) AS arrivals', [$start->toDateString()])
            ->groupBy('source', 'medium', 'campaign')->orderByDesc('arrivals')->get();

        $channels = [];
        foreach (self::CHANNELS as $channel => $label) {
            $subset = $rows->where('medium', $channel);
            $arrivals = (int) $subset->sum('arrivals');
            $channels[$channel] = ['name' => $label, 'now' => $arrivals, 'before' => (int) $subset->sum('total') - $arrivals];
        }
        $sources = $rows->groupBy('source')->map(static function ($group, $source) {
            $values = [];
            foreach (self::FAMILIES as $key => $label) {
                $values[$key] = (int) $group->where('campaign', $key)->sum('arrivals');
            }

            return ['name' => ToolTraffic::CHANNELS[$source], 'values' => $values, 'total' => array_sum($values)];
        })->where('total', '>', 0)->sortByDesc('total');

        return compact('channels', 'sources');
    }
}
