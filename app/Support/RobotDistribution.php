<?php

namespace App\Support;

use Illuminate\Support\Collection;

/** Shares of all robot hits in the journal window, before service filters or pagination. */
final class RobotDistribution
{
    public const CHECKS = ['internal', 'monitor'];
    public const EXCLUDED = [...self::CHECKS, 'direct', 'traffic'];

    private const OWNERS = [
        'Meta' => ['meta_indexer', 'meta', 'meta_agent', 'whatsapp'],
        'Google' => ['google', 'google_other', 'google_inspect', 'google_ads', 'google_lens', 'read_aloud'],
        'OpenAI' => ['oai_search', 'gpt', 'chatgpt', 'openai'],
        'Microsoft' => ['bing', 'linkedin'],
        'Amazon' => ['amazon_search', 'amazon'],
        'Linkup' => ['linkup', 'linkup_user'],
        'Apple' => ['apple'],
        'DuckDuckGo' => ['duckduckgo'],
        'Qwant' => ['qwant'],
        'X' => ['twitter'],
        'Slack' => ['slack'],
        'Telegram' => ['telegram'],
        'Discord' => ['discord'],
        'Non identifiés' => ['other'],
    ];

    // Keep frequent sources recognisable even when their ranking changes.
    private const COLORS = [
        'Meta' => '#2563eb', 'Google' => '#079681', 'OpenAI' => '#8054d8',
        'Microsoft' => '#0891b2', 'Amazon' => '#e78a19', 'Non identifiés' => '#78879e',
        'Origine non concordante' => '#c3404b',
    ];
    private const PALETTE = [
        '#d64d88', '#549334', '#5256ab', '#bc643b', '#267e99', '#a340a3',
        '#97841c', '#5673cb', '#ce5361', '#327051', '#9469be', '#ec7260',
    ];

    public static function make(Collection $hits, Collection $mismatches): array
    {
        $robots = $hits->except(self::EXCLUDED);
        $total = (int) $robots->sum();
        $owners = $agents = [];
        $names = [];
        foreach (self::OWNERS as $name => $keys) {
            foreach ($keys as $key) {
                $names[$key] = $name;
            }
        }
        foreach ($robots as $agent => $count) {
            $label = AutomatedTraffic::LABELS[$agent] ?? AutomatedTraffic::LABELS['other'];
            $owner = $names[$agent] ?? $label;
            $count = (int) $count;
            $disputed = (int) $mismatches->get($agent, 0);
            $agents[$label] = [$agent => $count];
            if ($count > $disputed) {
                $owners[$owner][$agent] = $count - $disputed;
            }
            if ($disputed) {
                $owners['Origine non concordante'][$agent] = $disputed;
            }
        }

        return [
            'total' => $total,
            'owners' => self::slices($owners, $total),
            'robots' => self::slices($agents, $total),
        ];
    }

    private static function slices(array $groups, int $total): array
    {
        if (! $total) {
            return [];
        }
        uasort($groups, static fn ($a, $b) => array_sum($b) <=> array_sum($a));
        $slices = [];
        $offset = $colorIndex = 0;
        foreach ($groups as $label => $agents) {
            $hits = array_sum($agents);
            $share = 100 * $hits / $total;
            $color = self::COLORS[$label] ?? match (array_key_first($agents)) {
                'meta_indexer' => self::COLORS['Meta'], 'google' => self::COLORS['Google'],
                'oai_search' => self::COLORS['OpenAI'], 'bing' => self::COLORS['Microsoft'],
                'amazon_search' => self::COLORS['Amazon'], 'other' => self::COLORS['Non identifiés'],
                default => self::PALETTE[$colorIndex++ % count(self::PALETTE)],
            };
            $slices[] = [
                'label' => $label, 'agents' => $agents, 'hits' => $hits, 'color' => $color,
                'percent' => self::percent($hits, $total),
                'offset' => round($offset, 6), 'size' => round($share, 6),
            ];
            $offset += $share;
        }

        return $slices;
    }

    public static function percent(int $hits, int $total): string
    {
        $share = 100 * $hits / $total;
        if ($share < .1) {
            return '< 0,1 %';
        }
        if ($hits < $total && $share > 99.9) {
            return '> 99,9 %';
        }

        return str_replace(',0', '', number_format($share, 1, ',', '')).' %';
    }
}
