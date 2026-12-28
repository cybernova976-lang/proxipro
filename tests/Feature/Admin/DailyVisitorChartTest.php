<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Services\UsageAnalytics;
use App\Support\DailyVisitorChart;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class DailyVisitorChartTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-28 06:00:00', 'UTC'));
        config(['admin.principal_admin.email' => 'owner@example.test', 'admin.guard_traffic' => false]);
        $this->withoutVite();
        $this->withHeader('User-Agent', 'Mozilla/5.0 (Android 14) AppleWebKit/537.36 Chrome/127.0 Mobile Safari/537.36');
    }

    private function metric(string $date, string $event, int $count, string $route = 'all'): void
    {
        DB::table('usage_daily_metrics')->insert([
            'metric_date' => $date, 'event_name' => $event, 'route_name' => $route,
            'count' => $count, 'device_type' => 'desktop', 'app_mode' => 'browser',
        ]);
    }

    private function site(): void
    {
        $this->postJson(route('usage.store'), [
            'event_name' => 'page_view', 'route_name' => 'homepage', 'app_mode' => 'browser',
        ])->assertNoContent();
    }

    private function tools(): void
    {
        $this->postJson(route('tool-usage.store'), [
            'page' => 'index', 'event' => 'view', 'mode' => 'browser',
        ])->assertNoContent();
    }

    public function test_a_session_counts_once_in_either_order_across_both_sections_per_utc_day(): void
    {
        $this->travelTo(Carbon::parse('2026-12-28 23:59:00', 'UTC'));
        $this->tools();
        $this->site();
        $this->tools();
        $this->actingAs(User::factory()->create());
        $this->site();
        $this->assertDatabaseHas('usage_daily_metrics', [
            'event_name' => UsageAnalytics::DAILY_VISITOR, 'metric_date' => '2026-12-28', 'count' => 1,
        ]);
        $this->travelTo(Carbon::parse('2026-12-29 00:01:00', 'UTC'));
        $this->site();
        $this->tools();
        $this->site();
        $this->assertSame(2, (int) DB::table('usage_daily_metrics')->where('event_name', UsageAnalytics::DAILY_VISITOR)->sum('count'));
        $this->assertSame('1', DailyVisitorChart::make(now())['weeks'][2]['days'][1]['display']);
        $this->flushSession();
        $this->tools();
        $this->assertSame('2', DailyVisitorChart::make(now())['weeks'][2]['days'][1]['display']);
    }

    public function test_privacy_automation_and_internal_requests_are_excluded_and_counts_are_server_only(): void
    {
        foreach (['session_start', UsageAnalytics::DAILY_VISITOR] as $event) {
            $this->postJson(route('usage.store'), ['event_name' => $event, 'app_mode' => 'browser'])
                ->assertUnprocessable();
        }
        $this->withHeader('DNT', '1');
        $this->site();
        $this->tools();
        $this->withHeader('DNT', '0')->withHeader('User-Agent', 'Googlebot/2.1');
        $this->site();
        $this->tools();
        $this->withHeader('User-Agent', 'Mozilla/5.0')->actingAs(User::factory()->principalAdmin()->create());
        $this->site();
        $this->tools();
        $this->assertDatabaseMissing('usage_daily_metrics', ['event_name' => UsageAnalytics::DAILY_VISITOR]);
    }

    public function test_pre_login_admin_visits_are_removed_from_the_combined_count(): void
    {
        $admin = User::factory()->principalAdmin()->create(['is_active' => true, 'password' => 'audience-test-2026']);
        $this->site();
        $this->tools();
        $this->assertDatabaseHas('usage_daily_metrics', ['event_name' => UsageAnalytics::DAILY_VISITOR, 'count' => 1]);
        $this->post(route('login'), ['email' => $admin->email, 'password' => 'audience-test-2026'])->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($admin);
        $this->assertSame('0', DailyVisitorChart::make(now())['weeks'][2]['days'][0]['display']);
    }

    public function test_monday_windows_cross_the_year_and_legacy_estimates_avoid_double_counting_tools(): void
    {
        $this->metric('2026-12-13', 'session_start', 45);
        $this->metric('2026-12-14', 'session_start', 9);
        $this->metric('2026-12-26', 'tool_visitor', 8, 'tools.audience.all.90');
        $this->metric('2026-12-27', 'session_start', 13);
        $this->metric('2026-12-27', 'page_view', 432);
        $this->metric('2026-12-27', 'tool_visitor', 3, 'tools.audience.all.90.via.search.FR');
        $this->metric('2026-12-27', 'tool_visitor', 1, 'tools.audience.r123.all.1.first.via.link.YT');
        $this->metric('2026-12-27', 'tool_visitor', 2, 'tools.audience.r123.all.0.first');
        $this->metric('2026-12-27', 'tool_visitor', 6, 'tools.audience.r123.index.90');
        $this->metric('2026-12-28', UsageAnalytics::DAILY_VISITOR, 1);
        $this->metric('2026-12-28', 'session_start', 2);
        $weeks = DailyVisitorChart::make(now())['weeks'];
        $this->assertSame('2026-12-14', $weeks[0]['days'][0]['iso']);
        $this->assertSame(9, $weeks[0]['peak']);
        $this->assertSame(['—', '—', '—', '—', '—', '8', '13–17'], array_column($weeks[1]['days'], 'display'));
        $this->assertSame('2', $weeks[2]['days'][0]['display']);
        $this->assertTrue($weeks[2]['days'][0]['current']);
        $this->assertTrue($weeks[2]['days'][1]['future']);
        $this->assertSame('2027-01-03', $weeks[2]['days'][6]['iso']);
        $this->assertSame('0', DailyVisitorChart::make(now()->addDay())['weeks'][2]['days'][1]['display']);
    }

    public function test_panel_refresh_can_update_visitors_independently_of_the_robot_counts(): void
    {
        $this->actingAs(User::factory()->delegatedAdmin('view_security_activity')->create());
        $url = route('admin.security-activity');
        $journal = route('admin.security-activity.journal', ['journal' => 'technique', 'activity' => 'robots']);
        $this->get($journal, ['X-Security-Panel' => '1'])->assertOk()
            ->assertSeeInOrder(['Passages des robots', 'Requêtes bloquées', 'Visiteurs par jour', 'Répartition des robots']);
        $headers = ['X-Security-Panel' => 'robots', 'X-Visitor-Chart' => DailyVisitorChart::make(now())['version']];
        $this->getJson($url, $headers)->assertOk()->assertJsonPath('visitorChart', null);
        $this->metric('2026-12-28', UsageAnalytics::DAILY_VISITOR, 10);
        $refresh = $this->getJson($url, $headers)->assertOk();
        $this->assertStringContainsString('10 visiteurs', $refresh->json('visitorChart'));
        $this->getJson($url, ['X-Security-Panel' => 'presence'])->assertOk()->assertJsonMissingPath('visitorChart');
        $this->get(route('admin.security-activity.journal', ['journal' => 'technique', 'activity' => 'checks']))
            ->assertOk()->assertDontSee('data-visitor-chart');
        $this->actingAs(User::factory()->delegatedAdmin('view_stats')->create())->get($journal)->assertForbidden();
    }
}
