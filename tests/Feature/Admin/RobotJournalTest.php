<?php

namespace Tests\Feature\Admin;

use App\Http\Middleware\TrafficGuard;
use App\Mail\PrincipalNoticeMail;
use App\Models\User;
use App\Services\SecurityAlertDelivery;
use App\Support\AutomatedTraffic;
use App\Support\RobotOrigins;
use App\Support\SiteCheck;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

final class RobotJournalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->freezeTime();
        config(['admin.railway_edge' => true]);
        Http::preventStrayRequests();
    }

    private function journal(array $filters = []): string
    {
        return route('admin.security-activity', ['journal' => 'technique'] + $filters);
    }

    public function test_new_agents_are_distinguished_without_trusting_names(): void
    {
        foreach ([
            'Google-Read-Aloud' => 'read_aloud', 'Qwantbot-news' => 'qwant',
            'CompanyDirectoryBot' => 'directory', 'ShapBot' => 'shap', 'LinkupBot' => 'linkup',
            'ChatGPT-User' => 'chatgpt', 'OAI-SearchBot' => 'oai_search', 'GPTBot' => 'gpt',
            'Meta-ExternalAgent' => 'meta_agent', 'Google-InspectionTool' => 'google_inspect',
            'meta-webindexer' => 'meta_indexer', 'Prokejem-Deployment-CheckBot' => 'monitor',
            'HaloBot' => 'halobot', 'KrakoBot' => 'krakobot', 'tphotobot' => 'tphotobot',
            'LinkedInBot' => 'linkedin', 'TelegramBot' => 'telegram', 'Twitterbot' => 'twitter',
            'Prokejem-Monitor' => 'monitor', 'curl' => 'monitor', 'UnknownCrawler' => 'other',
        ] as $name => $id) {
            $this->assertSame($id, AutomatedTraffic::identify("Mozilla/5.0 (compatible; $name/1.0)"));
        }
        $this->assertNull(AutomatedTraffic::identify('Mozilla/5.0 Android 10; Chrome/120 Mobile Safari/537.36'));
    }

    public function test_publisher_lists_handle_individual_addresses_ipv6_ranges_and_text_without_sharing_visitors(): void
    {
        Http::fake(function ($request) {
            $this->assertContains($request->url(), RobotOrigins::SOURCES);
            $this->assertSame('GET', $request->method());
            $this->assertFalse($request->hasHeader('X-Real-IP'));

            if ($request->url() === RobotOrigins::SOURCES['meta_indexer']) {
                return Http::response(['data' => [
                    'resource' => '32934', 'query_endtime' => '2026-12-27T00:00:00',
                    'prefixes' => [
                        ['prefix' => '66.249.66.10/32', 'timelines' => [['endtime' => '2026-12-27T00:00:00']]],
                        ['prefix' => '2001:4860:4801:10::/64', 'timelines' => [['endtime' => '2026-12-26T00:00:00']]],
                    ],
                ]]);
            }

            return str_ends_with($request->url(), '.txt') ? Http::response("66.249.66.10/32\n")
                : Http::response(['prefixes' => [
                    ['ipv6Prefix' => '2001:4860:4801:10::/64'], ['ipv4Prefix' => '66.249.66.10'],
                ]]);
        });
        $this->artisan('security:refresh-robots')->assertSuccessful();
        $request = Request::create('/', 'GET', [], [], [], ['HTTP_X_REAL_IP' => '66.249.66.10']);
        foreach (array_keys(RobotOrigins::SOURCES) as $key) {
            $this->assertSame('verified', RobotOrigins::check($key, $request), $key);
        }
        $this->assertSame('verified', RobotOrigins::check('meta_agent', $request));
        $request->headers->set('X-Real-IP', '2001:4860:4801:10::42');
        $this->assertSame('declared', RobotOrigins::check('meta_indexer', $request));
        $this->assertSame('verified', RobotOrigins::check('google', $request));
        $this->assertSame('mismatch', RobotOrigins::check('linkup', $request));
        foreach (['2001:db8:40::42', '192.0.2.10', '::1', '10.0.0.1', '100.64.0.1', 'not-an-ip'] as $specialIp) {
            $request->headers->set('X-Real-IP', $specialIp);
            $this->assertSame('unavailable', RobotOrigins::check('google', $request), $specialIp);
        }
        $this->assertSame('declared', RobotOrigins::check('other', $request));
        $request->headers->set('X-Forwarded-For', '66.249.66.10');
        $request->headers->remove('X-Real-IP');
        $this->assertSame('unavailable', RobotOrigins::check('google', $request));
        Http::assertSentCount(count(RobotOrigins::SOURCES));
    }

    public function test_bad_or_expired_lists_do_not_verify_a_visitor_or_erase_a_good_snapshot(): void
    {
        Http::fake([
            RobotOrigins::SOURCES['google'] => Http::sequence()
                ->push(['prefixes' => [['ipv4Prefix' => '66.249.66.0/24']]])
                ->push(['prefixes' => [['ipv4Prefix' => '0.0.0.0/0']]])
                ->push('redirect', 302, ['Location' => 'https://example.test/'])
                ->push(['prefixes' => []])->pushStatus(503),
        ]);
        $request = Request::create('/', 'GET', [], [], [], ['HTTP_X_REAL_IP' => '66.249.66.7']);
        $this->assertSame(1, RobotOrigins::refresh('google'));
        foreach (range(1, 4) as $n) {
            try {
                RobotOrigins::refresh('google');
                $this->fail('Invalid snapshot accepted');
            } catch (\UnexpectedValueException) {
                $this->assertSame('verified', RobotOrigins::check('google', $request));
            }
        }
        $this->travel(49)->hours();
        $this->assertSame('unavailable', RobotOrigins::check('google', $request));
        Http::assertSentCount(5);
    }

    public function test_separate_by_page_and_origin_in_the_same_minute_without_storing_private_parameters(): void
    {
        Cache::store('database')->put('robots:networks:read_aloud', ['66.249.66.0/24'], 900);
        $this->withHeaders(['User-Agent' => 'Google-Read-Aloud/1.0', 'X-Real-IP' => '66.249.66.9']);
        $this->get('/outils/remplir-formulaire-pdf?email=private@example.test')->assertOk();
        $this->get('/outils/remplir-formulaire-pdf?test=hidden')->assertOk();
        $this->get('/outils/modifier-pdf')->assertOk();
        $this->withHeader('X-Real-IP', '8.8.8.8')->get('/outils/modifier-pdf')->assertOk();
        $this->assertDatabaseCount('account_security_events', 3);
        $this->assertDatabaseHas('account_security_events', [
            'agent_key' => 'read_aloud', 'origin_state' => 'verified', 'hit_count' => 2,
            'public_path' => '/outils/remplir-formulaire-pdf',
        ]);
        $saved = DB::table('account_security_events')->get()->toJson();
        foreach (['66.249.66.9', 'private@example', 'hidden', 'Google-Read-Aloud/1.0'] as $sensitive) {
            $this->assertStringNotContainsString($sensitive, $saved);
        }
        $this->actingAs(User::factory()->delegatedAdmin('view_security_activity')->create());
        $this->get($this->journal())->assertOk()->assertSee('Origine vérifiée')
            ->assertSee('Remplir un formulaire PDF')->assertSee('Lecture à voix haute')
            ->assertSee('Origine non concordante')->assertSee('2 passages')->assertDontSee('Hors audience')
            ->assertViewHas('activityCounts', fn ($c) => $c === ['robots' => 4, 'checks' => 0, 'review' => 1]);
        $this->get($this->journal(['activity' => 'review']))->assertOk()
            ->assertViewHas('technicalEvents', fn ($rows) => $rows->total() === 1)
            ->assertSee('Origine non concordante')->assertDontSee('Origine vérifiée');
        Http::assertNothingSent();
    }

    public function test_shares_count_every_hit_once_across_the_window_and_keep_disputed_origins_separate(): void
    {
        $this->actingAs(User::factory()->delegatedAdmin('view_security_activity')->create());
        foreach ([
            ['meta_indexer', 12, 'verified'], ['meta', 2, 'declared'], ['whatsapp', 1, 'declared'],
            ['google', 2, 'verified'], ['google', 1, 'mismatch'], ['other', 2, null],
            ['monitor', 13, 'declared'], ['internal', 17, 'internal'], ['direct', 4, null],
            ['traffic', 1, null], [null, 8, null],
        ] as [$agent, $hits, $state]) {
            DB::table('account_security_events')->insert([
                'method' => 'tools', 'action' => $agent === 'traffic' ? 'traffic_limit' : 'exploration',
                'outcome' => 'visit', 'agent_key' => $agent, 'hit_count' => $hits,
                'origin_state' => $state, 'occurred_at' => now('UTC')->subHours(48),
            ]);
        }
        $response = $this->get($this->journal())->assertOk()->assertSee('Répartition des robots')
            ->assertSee('75 %')->assertSee('Meta-WebIndexer')->assertSee('60 %')
            ->assertViewHas('activityCounts', fn ($c) => $c === ['robots' => 20, 'checks' => 30, 'review' => 2]);
        $stats = $response->viewData('distribution');
        $this->assertSame(20, $stats['total']);
        $this->assertSame(20, array_sum(array_column($stats['robots'], 'hits')));
        $this->assertSame(20, array_sum(array_column($stats['owners'], 'hits')));
        $owners = collect($stats['owners'])->keyBy('label');
        $this->assertSame(15, $owners['Meta']['hits']);
        $this->assertSame(2, $owners['Google']['hits']);
        $this->assertSame(1, $owners['Origine non concordante']['hits']);
        $this->assertSame(2, $owners['Non identifiés']['hits']);
        $this->assertSame(100.0, array_sum(array_column($stats['owners'], 'size')));
        $this->get($this->journal(['activity' => 'robots']))->assertViewHas('distribution', $stats);
        foreach ([['activity' => 'review'], ['activity' => 'checks'], ['robot' => 'meta']] as $filter) {
            $this->get($this->journal($filter))->assertOk()->assertDontSee('data-robot-chart');
        }
        $this->travel(1)->second();
        $this->getJson($this->journal())->assertOk()->assertJsonPath('robotUpdate.counts.robots', 0)
            ->assertJsonPath('robotUpdate.html', fn ($html) => str_contains($html, 'Aucun passage de robot'));
    }

    public function test_hourly_robot_passages_cover_the_rolling_day_and_match_the_two_day_journal(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-28 13:15:00', 'UTC'));
        $this->actingAs(User::factory()->delegatedAdmin('view_security_activity')->create());
        foreach ([
            ['google', 2, '2026-12-27 13:15:00'], ['google', 5, '2026-12-27 13:14:59'],
            ['bing', 4, '2026-12-27 21:00:00'], ['other', 7, '2026-12-27 21:55:00'],
            ['google', 3, '2026-12-28 13:15:00'], ['google', 26, '2026-12-28 13:15:01'],
            ['google', 30, '2026-12-26 13:14:59'], ['monitor', 90, '2026-12-28 13:00:00'],
            ['internal', 80, '2026-12-28 13:00:00'], ['direct', 70, '2026-12-28 13:00:00'],
            ['traffic', 60, '2026-12-28 13:00:00'], [null, 50, '2026-12-28 13:00:00'],
        ] as [$agent, $hits, $when]) {
            DB::table('account_security_events')->insert([
                'method' => 'tools', 'action' => 'exploration', 'outcome' => 'visit',
                'agent_key' => $agent, 'hit_count' => $hits, 'occurred_at' => $when,
            ]);
        }
        $url = $this->journal(['activity' => 'robots']);
        $page = $this->get($url)->assertOk()->assertSeeInOrder(['Passages des robots', 'Pic horaire', 'Répartition des robots']);
        $trend = $page->viewData('trend');
        $points = $trend['points'];
        $this->assertCount(25, $points);
        $this->assertSame(16, $trend['total']);
        $this->assertSame(5, $trend['previous']);
        $this->assertSame($page->viewData('distribution')['total'], $trend['previous'] + array_sum(array_column($points, 'count')));
        $this->assertSame('16:15 – 17:00', $points[0]['range']);
        $this->assertSame(2, $points[0]['count']);
        $this->assertSame(0, $points[1]['count']);
        $this->assertSame(['count' => 11, 'hour' => '00', 'date' => '28/12', 'range' => '00:00 – 01:00'], $points[$trend['peak']]);
        $this->assertSame('16:00 – 16:15', $points[24]['range']);
        $this->assertSame(3, $points[24]['count']);
        $this->get($url, ['X-Security-Panel' => '1'])->assertOk()->assertSee('data-robot-trend', false);
        foreach (['checks', 'review'] as $filter) {
            $this->get($this->journal(['activity' => $filter]))->assertOk()->assertDontSee('data-robot-trend', false);
        }
        $this->get($this->journal(['robot' => 'google']))->assertOk()->assertDontSee('data-robot-trend', false);
    }

    public function test_robot_trend_rolls_forward_even_when_the_48_hour_distribution_has_not_changed(): void
    {
        $this->actingAs(User::factory()->delegatedAdmin('view_security_activity')->create());
        $url = route('admin.security-activity');
        DB::table('account_security_events')->insert([
            'method' => 'tools', 'action' => 'exploration', 'outcome' => 'visit',
            'agent_key' => 'bing', 'hit_count' => 8, 'occurred_at' => now('UTC')->subHours(24)->addSeconds(30),
        ]);
        $page = $this->get($this->journal(['activity' => 'robots']))->assertOk();
        $headers = ['X-Security-Panel' => 'robots', 'X-Robot-Version' => $page->viewData('distribution')['version'],
            'X-Robot-Trend' => $page->viewData('trend')['version']];
        $this->assertSame(8, $page->viewData('trend')['total']);
        $this->getJson($url, $headers)->assertOk()->assertJsonPath('robotUpdate', [])->assertJsonPath('robotTrend', null);
        $this->travel(61)->seconds();
        $this->getJson($url, $headers)->assertOk()->assertJsonPath('robotUpdate', [])
            ->assertJsonPath('robotTrend', fn ($html) => str_contains($html, 'Aucun passage de robot sur les 24 dernières heures'));
        $this->getJson($url, ['X-Security-Panel' => 'presence'])->assertOk()->assertJsonMissingPath('robotTrend');
    }

    public function test_chart_reuses_the_private_presence_refresh_and_changes_only_when_traffic_changes(): void
    {
        $url = $this->journal();
        $this->getJson($url)->assertUnauthorized();
        $this->actingAs(User::factory()->delegatedAdmin('view_stats')->create())->getJson($url)->assertForbidden();
        $this->actingAs(User::factory()->delegatedAdmin('view_security_activity')->create());
        $empty = $this->get($url)->assertOk()->assertSee('Aucun passage de robot')->viewData('distribution');
        $this->assertSame([], $empty['owners']);
        $this->withHeader('X-Robot-Version', $empty['version'])->getJson($url)
            ->assertOk()->assertJsonPath('robotUpdate', [])->assertHeader('Cache-Control', 'no-store, private');
        $row = ['agent_key' => 'oai_search', 'action' => 'exploration', 'method' => 'tools',
            'outcome' => 'visit', 'occurred_at' => now('UTC'), 'hit_count' => 42];
        DB::table('account_security_events')->insert($row);
        $this->getJson($url)->assertOk()->assertJsonPath('robotUpdate.counts.robots', 42)
            ->assertJsonPath('robotUpdate.html', fn ($html) => str_contains($html, '100 %') && str_contains($html, 'OpenAI'));
        $this->getJson(route('admin.security-activity'))->assertJsonPath('robotUpdate', []);
        $current = $this->get($url)->viewData('distribution');
        DB::table('account_security_events')->update(['agent_key' => 'bing']);
        $this->withHeader('X-Robot-Version', $current['version'])->getJson($url)
            ->assertOk()->assertJsonPath('robotUpdate.html', fn ($html) => str_contains($html, 'Microsoft') && ! str_contains($html, 'OpenAI'));
        $this->getJson($this->journal(['account' => User::factory()->create()->id]))->assertOk()
            ->assertJsonPath('robotUpdate.counts.robots', 0)->assertDontSee('Microsoft');
        Http::assertNothingSent();
    }

    public function test_one_card_per_agent_keeps_the_latest_hit_and_flags_older_incidents_across_pages(): void
    {
        $this->actingAs(User::factory()->delegatedAdmin('view_security_activity')->create());
        $base = ['method' => 'public_page', 'action' => 'exploration', 'outcome' => 'visit'];
        foreach (range(0, 27) as $index) {
            DB::table('account_security_events')->insert($base + [
                'agent_key' => 'oai_search', 'occurred_at' => now('UTC')->subMinutes($index),
                'origin_state' => $index === 26 ? 'mismatch' : 'verified',
                'hit_count' => match ($index) { 0 => 3, 26 => 2, default => 1 },
                'public_path' => '/ads/'.(500 + $index),
            ]);
        }
        DB::table('account_security_events')->insert($base + [
            'agent_key' => 'gpt', 'occurred_at' => now('UTC')->subSecond(), 'public_path' => '/contact',
        ]);
        DB::table('account_security_events')->insert($base + [
            'agent_key' => 'oai_search', 'occurred_at' => now('UTC')->subHours(49), 'public_path' => '/login',
        ]);

        $this->get($this->journal())->assertOk()->assertViewHas('technicalEvents', function ($groups) {
            $first = $groups->first();

            return $groups->total() === 2 && $first->agent_key === 'oai_search' && $first->latest->public_path === '/ads/500'
                && (int) $first->hits === 31 && (int) $first->flagged === 2
                && $first->history->count() === 10 && $first->history->total() === 27;
        })->assertSee('31 passages')->assertSee('28 passages précédents')->assertSee('2 à vérifier')
            ->assertSeeInOrder(['/ads/500', '/ads/501', '/ads/510', 'OpenAI · GPTBot'])->assertDontSee('/ads/511');
        $this->get($this->journal(['history' => 'oai_search', 'history_page' => 3]))->assertOk()
            ->assertSeeInOrder(['/ads/500', '/ads/521', '/ads/526', 'Origine non concordante', '/ads/527'])
            ->assertDontSee('/ads/510')->assertSee('28 passages précédents');
        $this->get($this->journal(['robot' => 'oai_search', 'activity' => 'review']))->assertOk()
            ->assertViewHas('technicalEvents', fn ($groups) => $groups->total() === 1 && (int) $groups->first()->hits === 2)
            ->assertSee('/ads/526')->assertDontSee('/ads/500')->assertDontSee('Origine vérifiée');
    }

    public function test_service_pages_never_split_an_agent_and_scoped_history_keeps_only_the_selected_account(): void
    {
        $user = User::factory()->create();
        $this->actingAs(User::factory()->delegatedAdmin('view_security_activity')->create());
        $agents = array_slice(array_keys(AutomatedTraffic::LABELS), 0, 13);
        foreach ($agents as $i => $key) {
            foreach ([null, $user->id] as $userId) {
                DB::table('account_security_events')->insert([
                    'agent_key' => $key, 'method' => 'password', 'action' => 'login', 'outcome' => 'invalid',
                    'user_id' => $userId, 'occurred_at' => now('UTC')->subMinutes($i),
                ]);
            }
        }
        $this->get($this->journal())->assertOk()->assertViewHas('technicalEvents', fn ($groups) =>
            $groups->total() === 13 && $groups->count() === 12 && $groups->sum('hits') === 24);
        $this->get($this->journal(['technical_page' => 2]))->assertOk()
            ->assertViewHas('distribution', fn ($stats) => $stats['total'] === 26 && count($stats['robots']) === 13)
            ->assertViewHas('technicalEvents', fn ($groups) => $groups->count() === 1 && $groups->first()->agent_key === $agents[12]
                && $groups->first()->history->count() === 1);
        $this->get($this->journal(['account' => $user->id, 'robot' => $agents[12]]))->assertOk()
            ->assertViewHas('technicalEvents', fn ($groups) => $groups->total() === 1 && $groups->first()->history->isEmpty())
            ->assertSee('1 passage')->assertDontSee('1 passage précédent');
    }

    public function test_an_anonymous_internal_check_can_only_be_proved_once_and_is_not_a_visitor(): void
    {
        Http::fake(function ($request) {
            $this->assertSame('https://www.prokejem.fr/login', $request->url());
            $this->withHeaders(['User-Agent' => $request->header('User-Agent')[0],
                'X-Prokejem-Check' => $request->header('X-Prokejem-Check')[0]]);
            $this->get('/login')->assertOk();
            $this->get('/login')->assertOk();

            return Http::response('OK');
        });
        $this->assertTrue(SiteCheck::run());
        $this->assertGuest();
        $this->withHeader('User-Agent', 'curl/8')->get('/login')->assertOk();
        $this->assertDatabaseHas('account_security_events', ['agent_key' => 'internal', 'hit_count' => 1]);
        $this->assertDatabaseHas('account_security_events', ['agent_key' => 'monitor', 'hit_count' => 2]);
        $this->actingAs(User::factory()->principalAdmin()->create());
        $this->get($this->journal(['activity' => 'checks']))->assertOk()
            ->assertSee('Contrôle interne confirmé')->assertSee('Vérification technique du site')
            ->assertViewHas('summary', fn ($s) => $s['robots'] === 0 && $s['checks'] === 3);
        $this->get($this->journal(['activity' => 'robots']))
            ->assertViewHas('technicalEvents', fn ($rows) => $rows->total() === 0);
    }

    public function test_site_check_is_scoped_to_one_production_deployment(): void
    {
        $initial = $this->app['env'];
        $vars = ['RAILWAY_ENVIRONMENT_NAME', 'RAILWAY_SERVICE_NAME', 'RAILWAY_DEPLOYMENT_ID'];
        $original = array_map('getenv', $vars);
        try {
            putenv('RAILWAY_ENVIRONMENT_NAME=production');
            putenv('RAILWAY_SERVICE_NAME=web');
            putenv('RAILWAY_DEPLOYMENT_ID=local-sample');
            $this->assertFalse(SiteCheck::due());
            $this->app['env'] = 'production';
            putenv('RAILWAY_SERVICE_NAME=worker');
            $this->assertFalse(SiteCheck::due());
            putenv('RAILWAY_SERVICE_NAME=web');
            putenv('RAILWAY_ENVIRONMENT_NAME=staging');
            $this->assertFalse(SiteCheck::due());
            putenv('RAILWAY_ENVIRONMENT_NAME=production');
            $this->assertSame('local-sample', SiteCheck::deployment());
            $this->assertTrue(SiteCheck::due());
            $this->assertFalse(SiteCheck::due());
            putenv('RAILWAY_DEPLOYMENT_ID=local-next');
            $this->assertTrue(SiteCheck::due());
            putenv('RAILWAY_DEPLOYMENT_ID');
            $this->assertFalse(SiteCheck::due());
        } finally {
            $this->app['env'] = $initial;
            foreach ($vars as $i => $key) {
                putenv($original[$i] === false ? $key : $key.'='.$original[$i]);
            }
        }
        Http::assertNothingSent();
    }

    public function test_an_old_unattributed_row_cannot_inherit_a_new_verification(): void
    {
        DB::table('account_security_events')->insert([
            'method' => 'tools', 'action' => 'exploration', 'outcome' => 'visit',
            'occurred_at' => now('UTC')->subHour(), 'agent_key' => 'other',
        ]);
        $this->actingAs(User::factory()->delegatedAdmin('view_security_activity')->create());
        $this->get($this->journal(['robot' => 'other']))->assertOk()
            ->assertSee('Robot non identifié')->assertSee('Ancien relevé')->assertSee('origine non vérifiée')
            ->assertSee('Prokejem Outils')->assertDontSee('Origine vérifiée');
        $this->getJson($this->journal(['robot' => 'untrusted']))->assertUnprocessable();
    }

    public function test_abnormally_fast_navigation_is_limited_regardless_of_agent_and_only_a_sustained_peak_alerts(): void
    {
        $root = storage_path('framework/testing/'.Str::uuid());
        File::ensureDirectoryExists($root.'/framework/cache');
        $original = storage_path();
        $this->app->useStoragePath($root);
        config(['admin.guard_traffic' => true, 'admin.principal_admin.email' => 'owner@example.test']);
        User::factory()->principalAdmin()->create(['is_active' => true]);
        Mail::fake();
        $guard = new TrafficGuard;
        $read = static function ($n, $path = '/login') use ($guard) {
            $request = Request::create($path, 'GET', [], [], [], [
                'HTTP_USER_AGENT' => $n % 2 ? 'Googlebot/2.1' : 'Mozilla/5.0',
                'HTTP_X_REAL_IP' => '192.0.2.8',
            ]);

            return $guard->handle($request, fn () => response('', 204))->getStatusCode();
        };
        try {
            for ($n = 1; $n <= 41; $n++) {
                $this->assertSame($n <= 40 ? 204 : 429, $read($n));
            }
            $this->assertSame(204, $read(0, '/outils'));
            SecurityAlertDelivery::run();
            Mail::assertNothingSent();
            $this->assertDatabaseHas('account_security_events', ['action' => 'traffic_limit', 'method' => 'login_read']);
            for (; $n <= 80; $n++) {
                $this->assertSame(429, $read($n));
            }
            for ($i = 1; $i <= 9; $i++) {
                $this->assertSame($i <= 8 ? 404 : 429, $read($i, '/wp-login.php'));
            }
            SecurityAlertDelivery::run();
            SecurityAlertDelivery::run();
            $this->assertDatabaseCount('account_security_events', 2);
            Mail::assertSent(PrincipalNoticeMail::class, 1);
            $this->travel(31)->seconds();
            $this->assertSame(204, $read(0));
        } finally {
            $this->app->useStoragePath($original);
            File::deleteDirectory($root);
        }
    }
}
