<?php

namespace Tests\Feature\Analytics;

use App\Models\UsageDailyMetric;
use App\Models\User;
use App\Services\ToolUsage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class VisitedPagesTest extends TestCase
{
    use RefreshDatabase;

    private function metric(string $event, string $key, int $count, int $daysAgo = 0, bool $pwa = false): void
    {
        // Match UsageAnalytics::record, including the date-only key on SQLite.
        UsageDailyMetric::query()->insert([
            'metric_date' => today()->subDays($daysAgo)->toDateString(),
            'event_name' => $event,
            'route_name' => $key,
            'device_type' => $pwa ? 'mobile' : 'desktop',
            'app_mode' => $pwa ? 'pwa' : 'browser',
            'count' => $count,
        ]);
    }

    public function test_combines_only_views_and_keeps_totals_consistent_across_spaces_and_resets(): void
    {
        $this->metric('page_view', 'homepage', 6);
        $this->metric('page_view', 'homepage', 1, 1, true);
        $this->metric('page_view', 'pro.invoices', 4);
        $this->metric('tool_view', 'tools.audience.index', 3, 6);
        $this->metric('tool_view', 'tools.audience.r123.index.via.direct', 5, 0, true);
        $this->metric('tool_view', 'tools.audience.r456.index.via.google', 2);
        $this->metric('tool_view', 'tools.audience.pdf-form.via.direct', 1);
        $this->metric('page_view', 'admin.users', 12);
        $this->metric('page_view', 'tools.index', 3);
        $this->metric('page_view', 'ads.index', 0);
        $this->metric('tool_view', 'tools.index', 35);
        $this->metric('tool_view', 'tools.audience.unknown', 12);
        $this->metric('tool_visitor', 'tools.audience.index', 10);
        $this->metric('tool_export', 'tools.audience.index', 8);
        $this->metric('page_view', 'register', 20, 7);
        $this->metric('session_start', 'other', 2);

        $this->actingAs(User::factory()->delegatedAdmin('view_stats')->create());
        $report = $this->get(route('admin.usage', ['period' => 7]))->assertOk()
            ->assertSee('Pages visitées')->assertSee('id="pages"', false)
            ->assertDontSee('tools.audience')->assertDontSee('admin.users');
        $this->assertSame(['all' => 22, 'site' => 7, 'tools' => 11, 'pro' => 4], $report->viewData('totals'));
        $this->assertSame([10, 7, 4, 1], $report->viewData('pages')->pluck('count')->all());
        $this->assertSame(22, $report->viewData('summary')['page_views']);
        $this->assertSame(2, $report->viewData('summary')['sessions']);
        $this->assertSame(22, $report->viewData('dailyUsage')->sum('page_views'));
        $this->assertSame(6, $report->viewData('dailyUsage')->sum('pwa_views'));
        $this->assertSame(6, $report->viewData('deviceBreakdown')['mobile']);

        $filtered = $this->get(route('admin.usage', ['period' => 7, 'space' => 'tools']))->assertOk();
        $this->assertSame(['Accueil des outils', ToolUsage::pages()['pdf-form']], $filtered->viewData('pages')->pluck('label')->all());
        $this->assertSame(22, $filtered->viewData('summary')['page_views']);
    }

    public function test_full_ranking_uses_only_public_labels_even_for_unknown_keys(): void
    {
        foreach (['homepage', 'login', 'register', 'ads.index', 'ads.show', 'ads.create', 'messages.index',
            'pro.quotes', 'pro.account-status', 'pro.einvoices.simulator', 'profile.public', 'contact.index'] as $name) {
            $this->metric('page_view', $name, 2);
        }
        $this->metric('page_view', 'profile.membre-confidentiel', 5);
        $this->metric('page_view', 'other', 2);
        $report = $this->actingAs(User::factory()->delegatedAdmin('view_stats')->create())
            ->get(route('admin.usage', ['space' => 'invalid']))->assertOk()
            ->assertSee('Autres pages')->assertDontSee('membre-confidentiel')
            ->assertSee('Simulateur de facturation électronique')->assertDontSee('pro.einvoices.simulator');
        $this->assertCount(13, $report->viewData('pages'));
        $this->assertSame(['space' => 'site', 'label' => 'Autres pages', 'count' => 7], $report->viewData('pages')->first());
    }

    public function test_inclusive_dates_and_invalid_range_fallback(): void
    {
        $this->actingAs(User::factory()->delegatedAdmin('view_stats')->create());
        foreach ([0, 1, 2, 6, 7, 29, 30, 89, 90] as $day) {
            $this->metric('page_view', 'homepage', $day + 1, $day);
        }
        foreach ([1 => 1, 'yesterday' => 2, 7 => 13, 30 => 51, 90 => 172] as $preset => $count) {
            $report = $this->get(route('admin.usage', ['period' => $preset]))->assertOk();
            $this->assertSame($count, $report->viewData('totals')['all']);
        }

        $custom = ['period' => 'custom', 'from' => today()->subDays(7)->toDateString(), 'to' => today()->subDay()->toDateString()];
        $report = $this->get(route('admin.usage', $custom))->assertOk()->assertViewHas('period', 7);
        $this->assertSame(20, $report->viewData('totals')['all']);
        $this->get(route('admin.usage', ['space' => 'pro'] + $custom))->assertOk()->assertSee('Aucune vue enregistrée');
        foreach (['not-a-date', today()->toDateString(), today()->subYears(3)->toDateString()] as $from) {
            $this->get(route('admin.usage', ['from' => $from] + $custom))->assertOk()
                ->assertViewHas('period', 30)->assertSee('Les 30 derniers jours sont affichés');
        }
    }
}
