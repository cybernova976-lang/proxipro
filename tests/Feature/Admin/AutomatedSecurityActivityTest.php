<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Support\AccountSecurityActivity;
use App\Support\AutomatedTraffic;
use App\Support\SecurityAlerts;
use App\Support\UserLoginHistory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Socialite\Facades\Socialite;
use Tests\TestCase;

class AutomatedSecurityActivityTest extends TestCase
{
    use RefreshDatabase;

    private const ROBOT = 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; Amzn-SearchBot/0.1) Chrome/133.0 Safari/537.36';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->freezeTime();
        config([
            'services.google.client_id' => 'dummy',
            'services.google.client_secret' => 'dummy',
            'services.google.redirect' => route('social.callback', 'google'),
        ]);
    }

    public function test_bare_google_callback_is_a_technical_visit_and_never_opens_a_session(): void
    {
        $url = route('social.callback', 'google');
        $this->withHeader('User-Agent', self::ROBOT);
        $this->get($url)->assertRedirect(route('login'));
        $this->get($url)->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('account_security_events', 1);
        $this->assertDatabaseHas('account_security_events', [
            'action' => 'exploration', 'method' => 'google_return', 'agent_key' => 'amazon_search',
            'attempted_email' => null, 'user_id' => null, 'hit_count' => 2,
        ]);
        $this->withHeader('User-Agent', 'Mozilla/5.0 Chrome/133.0')->get($url)->assertRedirect(route('login'));
        $this->assertGuest();
        $this->actingAs(User::factory()->delegatedAdmin('view_security_activity')->create());
        $this->get(route('admin.security-activity'))->assertOk()
            ->assertViewHas('eventCount', 0)->assertViewHas('alerts', [])
            ->assertViewHas('summary', fn ($s) => $s['attempts'] === 0 && $s['logins'] === 0 && $s['robots'] === 2 && $s['direct'] === 1)
            ->assertDontSee('Compte non identifié');
        $this->get(route('admin.security-activity', ['journal' => 'technique', 'robot' => 'amazon_search']))
            ->assertOk()->assertSee('Amzn-SearchBot')->assertSee('2 passages')->assertSee('Aucune connexion ouverte')
            ->assertViewHas('technicalEvents', fn ($rows) => $rows->total() === 1)
            ->assertDontSee('AppleWebKit')->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_direct_visit_preserves_a_google_request_in_progress_and_a_mismatch_is_rejected(): void
    {
        $url = route('social.callback', 'google');
        $this->withSession(['state' => 'demo-token'])->get($url)
            ->assertRedirect(route('login'))->assertSessionHas('state', 'demo-token');
        $this->assertDatabaseHas('account_security_events', ['action' => 'exploration', 'agent_key' => 'direct']);
        $this->get($url.'?code=unused-code&state=other')->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertDatabaseHas('account_security_events', ['method' => 'google', 'outcome' => 'state_mismatch']);
        $this->assertStringNotContainsString('unused-code', DB::table('account_security_events')->get()->toJson());
    }

    public function test_background_sessions_without_visible_page_signals_do_not_count_as_visitors(): void
    {
        config(['session.driver' => 'database']);
        $this->actingAs(User::factory()->delegatedAdmin('view_security_activity')->create());
        foreach (['Mozilla/5.0 Chrome/133.0', self::ROBOT, 'bingbot/2.0', 'Mozilla/5.0 Firefox/120'] as $i => $ua) {
            DB::table('sessions')->insert([
                'id' => 'guest-'.$i, 'user_agent' => $ua, 'user_id' => null, 'payload' => '',
                'last_activity' => now()->subMinutes($i === 3 ? 6 : 1)->timestamp,
            ]);
        }
        $url = route('admin.security-activity');
        $this->getJson($url)->assertOk()->assertJsonPath('guestSessions', 0);
        $this->get($url)->assertOk()->assertViewHas('guestSessions', 0);
    }

    public function test_classified_legacy_google_visit_leaves_the_original_event_intact(): void
    {
        DB::table('account_security_events')->insert([
            'method' => 'google', 'action' => 'login', 'outcome' => 'expired',
            'occurred_at' => now('UTC')->subDay(), 'agent_key' => 'amazon_search',
        ]);
        $this->actingAs(User::factory()->principalAdmin()->create());
        $this->get(route('admin.security-activity'))->assertViewHas('summary', fn ($s) => $s['attempts'] === 0 && $s['robots'] === 1);
        $this->get(route('admin.security-activity', ['journal' => 'technique']))->assertOk()
            ->assertSee('Amzn-SearchBot')->assertSee('Retour Google sans session valide')->assertSee('Aucune connexion ouverte');
        $this->assertDatabaseHas('account_security_events', ['method' => 'google', 'action' => 'login', 'outcome' => 'expired']);
    }

    public function test_cancellation_requires_the_matching_one_use_state_and_does_not_count_as_failure(): void
    {
        $url = route('social.callback', ['provider' => 'google', 'state' => 'demo-token', 'error' => 'access_denied']);
        $this->withSession(['state' => 'demo-token'])->get($url)
            ->assertRedirect(route('login'))->assertSessionMissing('state');
        $this->assertGuest();
        $this->assertDatabaseHas('account_security_events', ['outcome' => 'cancelled']);
        $this->get($url)->assertRedirect(route('login'));
        $this->assertDatabaseHas('account_security_events', ['outcome' => 'expired']);
        $this->withSession(['state' => 'other'])->get($url)->assertRedirect(route('login'));
        $this->assertDatabaseHas('account_security_events', ['outcome' => 'state_mismatch']);
        $this->withSession(['state' => 'demo-token'])->get(str_replace('access_denied', 'server_error', $url))->assertRedirect(route('login'));
        $this->assertGuest();
        $this->actingAs(User::factory()->principalAdmin()->create());
        $this->get(route('admin.security-activity', ['outcome' => 'failures']))->assertOk()
            ->assertViewHas('summary', fn ($s) => $s['attempts'] === 3 && $s['cancelled'] === 1)
            ->assertViewHas('eventCount', 3)->assertSee('Session expirée')->assertSee('ne correspond pas')
            ->assertSee('Google a renvoyé une erreur')->assertDontSee('demo-token');
        $this->get(route('admin.security-activity', ['outcome' => 'cancelled']))->assertViewHas('eventCount', 1);
    }

    public function test_technical_errors_and_incomplete_profiles_have_different_reasons(): void
    {
        $driver = \Mockery::mock();
        Socialite::shouldReceive('driver')->with('google')->andReturn($driver);
        $driver->shouldReceive('user')->once()->andThrow(new \RuntimeException('private-provider-data'));
        $driver->shouldReceive('user')->once()->andReturn((new \Laravel\Socialite\Two\User)->map(['id' => 'demo']));
        $this->get(route('social.callback', 'google'))->assertRedirect(route('login'));
        $this->get(route('social.callback', 'google'))->assertRedirect(route('login'));
        $this->assertGuest();
        $this->actingAs(User::factory()->principalAdmin()->create())->get(route('admin.security-activity'))
            ->assertOk()->assertSee('Erreur technique pendant')->assertSee('Google n’a pas fourni')
            ->assertDontSee('private-provider-data')->assertViewHas('alerts', []);
    }

    public function test_automated_browsing_is_separate_from_tools_general_metrics_and_campaigns(): void
    {
        foreach (['Googlebot/2.1' => 'google', 'bingbot/2.0' => 'bing', self::ROBOT => 'amazon_search',
            'facebookexternalhit/1.1' => 'meta', 'HeadlessChrome/150' => 'monitor', 'ExampleCrawler/2' => 'other'] as $ua => $key) {
            $this->assertSame($key, AutomatedTraffic::identify($ua));
            $this->withHeader('User-Agent', $ua)->get(route('tools.index', ['utm_source' => 'google', 'utm_medium' => 'cpc', 'utm_campaign' => 'not-saved']))->assertOk();
            $this->postJson(route('tool-usage.store'), ['page' => 'index', 'event' => 'view', 'mode' => 'browser'])->assertNoContent();
            $this->postJson(route('usage.store'), ['event_name' => 'page_view', 'route_name' => 'homepage', 'app_mode' => 'browser'])->assertNoContent();
            $this->assertDatabaseHas('account_security_events', ['agent_key' => $key, 'method' => 'tools']);
        }
        $this->assertDatabaseCount('usage_daily_metrics', 0);
        $this->assertDatabaseCount('campaign_daily_metrics', 0);
        $this->assertStringNotContainsString('not-saved', DB::table('account_security_events')->get()->toJson());
        $this->actingAs(User::factory()->delegatedAdmin('view_stats')->create())
            ->get(route('admin.security-activity', ['journal' => 'technique']))->assertForbidden();
    }

    public function test_alerts_include_refused_credentials_even_under_a_bot_name_but_never_hide_a_success(): void
    {
        $member = User::factory()->create();
        $this->withHeader('User-Agent', self::ROBOT)->get(route('login'))->assertOk();
        for ($i = 0; $i < 5; $i++) {
            AccountSecurityActivity::record('login', 'password', 'invalid', $member->id);
        }
        UserLoginHistory::record($member, 'google');
        $this->actingAs(User::factory()->principalAdmin()->create());
        $url = route('admin.security-activity');
        $this->get($url)->assertOk()->assertSee('Refus répétés sur un compte')
            ->assertViewHas('summary', fn ($s) => $s['logins'] === 1 && !$s['attempts'] && $s['robots'] === 6);
        $this->getJson($url)->assertJsonPath('alertCount', 1);
        $this->get($url.'?account='.User::factory()->create()->id)->assertViewHas('alerts', [])->assertDontSee($member->email);
        $this->travel(49)->hours();
        $this->assertSame([], SecurityAlerts::recent(now('UTC')));
    }

    public function test_alerts_use_a_rolling_window_and_ignore_isolated_incidents_and_cancelled_requests(): void
    {
        for ($i = 0; $i < 15; $i++) {
            AccountSecurityActivity::visit('google_return', 'amazon_search');
            AccountSecurityActivity::record('login', 'google', 'cancelled');
        }
        AccountSecurityActivity::record('login', 'google', 'provider_error');
        $this->travel(11)->minutes();
        AccountSecurityActivity::record('login', 'google', 'failed');
        AccountSecurityActivity::record('login', 'google', 'failed');
        $this->assertSame([], SecurityAlerts::recent(now('UTC')));
        AccountSecurityActivity::record('login', 'google', 'missing_email');
        $this->assertArrayHasKey('google', SecurityAlerts::recent(now('UTC')));
        $this->assertDatabaseHas('account_security_events', ['agent_key' => 'amazon_search', 'hit_count' => 15]);
    }

    public function test_other_alert_thresholds_are_independent_and_counted_in_the_admin_badge(): void
    {
        $thresholds = [
            'mismatch' => ['login', 'google', 'state_mismatch', 3],
            'expired' => ['login', 'google', 'expired', 5],
            'sms' => ['sms_check', 'sms', 'invalid', 5],
            'refusals' => ['login', 'password', 'limited', 10],
        ];
        foreach ($thresholds as $kind => [$action, $method, $outcome, $limit]) {
            for ($n = 1; $n < $limit; $n++) {
                AccountSecurityActivity::record($action, $method, $outcome);
            }
            $this->assertArrayNotHasKey($kind, SecurityAlerts::recent(now('UTC')));
            AccountSecurityActivity::record($action, $method, $outcome);
            $this->assertArrayHasKey($kind, SecurityAlerts::recent(now('UTC')));
        }
        $this->actingAs(User::factory()->delegatedAdmin('view_security_activity')->create());
        $this->getJson(route('admin.security-activity'))->assertOk()->assertJsonPath('alertCount', 4);
    }
}
