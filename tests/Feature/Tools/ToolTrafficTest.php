<?php

namespace Tests\Feature\Tools;

use App\Models\User;
use App\Services\UsageAnalytics;
use App\Support\ToolTraffic;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ToolTrafficTest extends TestCase
{
    use RefreshDatabase;

    private function viewTool(string $page, string $origin): void
    {
        $this->postJson(route('tool-usage.store'), compact('page', 'origin') + [
            'mode' => 'browser', 'event' => 'view',
        ])->assertNoContent();
    }

    public function test_landing_classifies_only_known_sources_and_never_uses_a_private_url(): void
    {
        $this->withoutVite();
        $url = route('tools.index');
        foreach ([
            ['?via=whatsapp&apercu=01234567', 'https://google.fr/', 'link_whatsapp'],
            ['?via=copie', '', 'link_copie'],
            ['?via=copie', 'https://l.instagram.com/', 'shared_instagram'],
            ['?via=partage&fbclid=unknown-123', '', 'shared_facebook'],
            ['?via=partage', '', 'link_partage'],
            ['?apercu=01234567', '', 'direct'],
            ['?utm_source=IG', '', 'utm_instagram'],
            ['?utm_source=unknown-123', '', 'utm_other'],
            ['?via[]=x', '', 'direct'],
            ['?fbclid=unknown-123', '', 'utm_facebook'],
            ['?gclid=unknown-123', '', 'utm_google'],
            ['', 'https://www.google.fr/search?q=unknown-123', 'ref_google'],
            ['', 'https://l.facebook.com/', 'ref_facebook'],
            ['', 'https://google.fr.example.net/', 'external'],
            ['', 'https://unrelated.example/unknown-123', 'external'],
            ['', route('homepage'), 'internal'],
        ] as [$query, $referer, $origin]) {
            $this->get($url.$query, ['Referer' => $referer])->assertOk()->assertSee('data-origin="'.$origin.'"', false);
        }
        foreach (array_keys(ToolTraffic::CHANNELS) as $channel) {
            $this->assertArrayHasKey('link_'.$channel, ToolTraffic::sources());
        }
        $this->assertDatabaseCount('usage_daily_metrics', 0);
    }

    public function test_first_origin_survives_reload_navigation_and_date_changes_without_counting_a_session_twice(): void
    {
        $this->withoutVite();
        $this->travelTo(today()->setTime(12, 0));
        $this->withServerVariables(['REMOTE_ADDR' => '8.8.8.8']);
        $this->viewTool('index', 'link_whatsapp');
        $this->viewTool('index', 'direct');
        $this->viewTool('pdf-form', 'internal');
        foreach (['file', 'start', 'export'] as $event) {
            $this->postJson(route('tool-usage.store'), ['page' => 'pdf-form', 'event' => $event, 'mode' => 'browser'])->assertNoContent();
        }
        $this->travel(1)->day();
        $this->viewTool('pdf-form', 'ref_google');
        $this->assertStringNotContainsString('8.8.8.8', DB::table('usage_daily_metrics')->get()->toJson());
        $admin = User::factory()->principalAdmin()->create();
        $this->actingAs($admin)->get(route('admin.tools'))->assertOk()
            ->assertSee('D’où viennent les visites')->assertSee('Créer un lien de partage par canal')
            ->assertViewHas('channels', fn ($rows) => array_keys($rows) === ['link_whatsapp']
                && $rows['link_whatsapp']['visitor'] === 1 && $rows['link_whatsapp']['view'] === 4
                && $rows['link_whatsapp']['starts'] === 1 && $rows['link_whatsapp']['export'] === 1)
            ->assertViewHas('countries', ['US' => 1]);
        $this->get(route('admin.tools', ['period' => 1]))->assertOk()
            ->assertViewHas('channels', fn ($rows) => $rows['link_whatsapp']['visitor'] === 1 && $rows['link_whatsapp']['view'] === 1);
        $csv = $this->get(route('admin.tools', ['outil' => 'pdf-form', 'format' => 'canaux']))->assertOk()->streamedContent();
        $this->assertStringContainsString('WhatsApp;"Lien de partage";1;2;1;1;0;0', $csv);
        $this->assertStringNotContainsString('8.8.8.8', $csv);
    }

    public function test_reset_and_history_preserve_channel_totals_and_unknown_country(): void
    {
        $this->withoutVite();
        $visitor = User::factory()->create();
        $admin = User::factory()->principalAdmin()->create();
        $this->actingAs($visitor);
        $this->viewTool('index', 'ref_google');
        $this->actingAs($admin)->post(route('admin.tools.reset'), ['confirmation' => 1, 'depuis' => 0])->assertSessionHas('success');
        $this->actingAs($visitor);
        $this->viewTool('index', 'link_email');
        $this->actingAs($admin)->get(route('admin.tools'))->assertOk()
            ->assertViewHas('countries', ['ZZ' => 1])
            ->assertViewHas('channels', fn ($rows) => array_keys($rows) === ['link_email'] && $rows['link_email']['visitor'] === 1);
        $this->get(route('admin.tools', ['cumul' => 1]))
            ->assertViewHas('channels', fn ($rows) => count($rows) === 2 && $rows['ref_google']['visitor'] === 1
                && $rows['link_email']['visitor'] === 0 && array_sum(array_column($rows, 'view')) === 2);
    }

    public function test_tests_privacy_signals_and_admin_visits_are_excluded_but_a_regular_visitor_is_counted(): void
    {
        $this->withoutVite();
        $this->withHeader('User-Agent', 'Mozilla/5.0');
        foreach ([['X-Prokejem-Test', '1'], ['DNT', '1'], ['Sec-GPC', '1'], ['User-Agent', 'OpenAI-Codex/1.0'],
            ['User-Agent', 'Prokejem-Deployment-Monitor/1.0'], ['User-Agent', 'HeadlessChrome/128'], ['User-Agent', 'GPTBot/1.0']] as [$header, $value]) {
            $this->withHeader($header, $value);
            $this->get(route('tools.index', ['utm_source' => 'newsletter']))->assertOk();
            $this->viewTool('index', 'link_whatsapp');
            $this->postJson(route('usage.store'), ['event_name' => 'page_view', 'app_mode' => 'browser', 'route_name' => 'tools.index'])->assertNoContent();
            $this->withoutHeader($header);
        }
        $this->assertDatabaseCount('campaign_daily_metrics', 0);
        $this->assertDatabaseCount('usage_daily_metrics', 0);
        $this->withHeader('User-Agent', 'Mozilla/5.0');
        $this->viewTool('index', 'ref_chatgpt');
        $this->actingAs(User::factory()->principalAdmin()->create())
            ->get(route('admin.tools'))->assertOk()->assertCookie(UsageAnalytics::EXCLUSION_COOKIE, '1')
            ->assertViewHas('summary', fn ($s) => $s['visitor'] === 1 && $s['view'] === 1);
    }

    public function test_admin_sign_in_only_retracts_its_own_guest_subtotals(): void
    {
        $this->withoutVite();
        $this->withHeader('User-Agent', 'Mozilla/5.0');
        $this->viewTool('index', 'link_whatsapp');
        $this->flushSession();
        $this->get(route('tools.index', ['utm_source' => 'instagram']))->assertOk();
        $this->assertDatabaseHas('campaign_daily_metrics', ['event_name' => 'visit', 'source' => 'instagram', 'count' => 1]);
        $this->assertDatabaseHas('campaign_daily_metrics', ['event_name' => 'visibility_entry', 'source' => 'instagram', 'count' => 1]);
        $this->assertDatabaseCount('campaign_daily_metrics', 2);
        $this->postJson(route('usage.store'), ['event_name' => 'page_view', 'app_mode' => 'browser', 'route_name' => 'tools.index'])->assertNoContent();
        $this->viewTool('index', 'link_whatsapp');
        $this->viewTool('index', 'direct');
        $this->viewTool('pdf-form', 'internal');
        config(['admin.principal_admin.email' => 'administration@example.test']);
        $admin = User::factory()->principalAdmin()->create(['is_active' => true, 'password' => 'audience-test-2026']);
        $this->post(route('login'), ['email' => $admin->email, 'password' => 'audience-test-2026'])
            ->assertSessionHasNoErrors()->assertCookie(UsageAnalytics::EXCLUSION_COOKIE, '1');
        $this->assertAuthenticatedAs($admin);
        $this->assertSame(0, (int) DB::table('campaign_daily_metrics')->sum('count'));
        $this->assertSame(0, (int) DB::table('usage_daily_metrics')->where('event_name', 'page_view')->sum('count'));
        $this->assertSame(1, (int) DB::table('usage_daily_metrics')->where('event_name', 'tool_view')->sum('count'));
        $this->assertSame(1, (int) DB::table('usage_daily_metrics')->where('event_name', 'tool_visitor')->whereLike('route_name', '%.all.%')->sum('count'));
    }

    public function test_browser_cannot_send_addresses_or_forge_countries_and_other_dimensions(): void
    {
        $input = ['event' => 'view', 'page' => 'index', 'mode' => 'browser'];
        foreach ([['ip' => '8.8.8.8'], ['country' => 'FR'], ['origin' => 'unknown.example'], ['origin' => 'link_sms.FR'],
            ['origin' => 'ref_private'], ['origin' => '123@example.test'], ['origin' => ['link_sms']]] as $extra) {
            $this->postJson(route('tool-usage.store'), $input + $extra)->assertUnprocessable();
        }
        $this->postJson(route('tool-usage.store'), ['event' => 'export', 'origin' => 'link_sms'] + $input)->assertUnprocessable();
        $this->assertDatabaseCount('usage_daily_metrics', 0);
    }
}
