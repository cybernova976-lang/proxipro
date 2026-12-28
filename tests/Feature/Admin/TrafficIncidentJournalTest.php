<?php

namespace Tests\Feature\Admin;

use App\Http\Middleware\TrafficGuard;
use App\Models\User;
use App\Services\CloudflareIncidentJournal;
use App\Services\TrafficIncidentJournal;
use App\Support\BlockedRequestChart;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

final class TrafficIncidentJournalTest extends TestCase
{
    use RefreshDatabase;

    private string $original;
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-27 09:00:01', 'UTC'));
        $this->original = storage_path();
        $this->root = storage_path('framework/testing/'.Str::uuid());
        File::ensureDirectoryExists($this->root.'/framework/cache');
        $this->app->useStoragePath($this->root);
        config(['admin.guard_traffic' => true, 'admin.railway_edge' => true, 'admin.principal_admin.email' => 'owner@example.test']);
    }

    protected function tearDown(): void
    {
        $this->app->useStoragePath($this->original);
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    private function hit(string $path, string $address = '192.0.2.1', int $status = 200, ?string $login = null)
    {
        $request = Request::create($path, 'GET', [], [], [], [
            'HTTP_X_REAL_IP' => $address, 'HTTP_CF_CONNECTING_IP' => '192.0.2.42',
        ]);
        if ($login) {
            $request->attributes->set(TrafficIncidentJournal::LOGIN, $login);
        }

        return (new TrafficGuard)->handle($request, fn () => response('', $status));
    }

    public function test_every_repeated_send_counts_even_with_the_same_source_path_and_second(): void
    {
        $events = [];
        for ($i = 1; $i <= 20; $i++) {
            $this->hit('/outils', status: 429);
            $events[] = [
                'datetime' => now('UTC')->toIso8601ZuluString(), 'rayName' => sprintf('%016x', $i),
                'action' => 'block', 'source' => 'firewallCustom', 'ruleId' => 'one-rule',
                'clientRequestHTTPHost' => 'www.prokejem.fr', 'clientRequestPath' => '/outils',
            ];
        }
        // A second rule for the first send and a second import do not represent extra sends.
        $events[] = ['ruleId' => 'another-rule'] + $events[0];
        $collector = new CloudflareIncidentJournal;
        $collector->import($events);
        $collector->import($events);
        $this->travel(60)->seconds();
        TrafficIncidentJournal::collect();
        $chart = BlockedRequestChart::make(now('UTC'));
        $this->assertSame(20, $chart['prokejem']);
        $this->assertSame(20, $chart['cloudflare']);
        $this->assertSame(40, $chart['total']);
        $this->assertSame(40, $chart['points'][$chart['peak']]['count']);
    }

    public function test_bounded_private_summary_groups_only_signal_minutes_and_does_not_infer_login_from_http(): void
    {
        $this->hit('/outils?token=prive');
        $this->hit('/outils?token=autre');
        $this->hit('/login');
        $this->hit('/login', status: 422, login: 'invalid');
        for ($i = 0; $i < 11; $i++) {
            $this->hit('/.env');
        }
        $this->hit('/.env', '192.0.2.2');
        $this->hit('/bienvenue', '192.0.2.3');
        foreach (glob(storage_path('framework/cache/security-minute-*')) as $file) {
            foreach (['192.0.2.', 'token', 'prive', 'outils', '.env'] as $sensitive) {
                $this->assertStringNotContainsString($sensitive, file_get_contents($file));
            }
        }
        TrafficIncidentJournal::collect();
        $this->assertDatabaseCount('security_incident_windows', 0);
        $this->travel(60)->seconds();
        $this->artisan('security:collect-incidents')->assertSuccessful();
        TrafficIncidentJournal::collect();
        $this->assertDatabaseCount('security_incident_windows', 2);
        $this->assertDatabaseHas('security_incident_windows', [
            'requests' => 15, 'paths' => 3, 'peak' => 15, 'severity' => 2, 'missing' => 8,
            'probes' => 11, 'blocked' => 3, 'ok' => 3, 'logins' => 0, 'refusals' => 1,
        ]);
        $this->assertDatabaseHas('security_traffic_minutes', ['requests' => 17, 'probes' => 12, 'refusals' => 1]);
        $this->travel(8)->days();
        TrafficIncidentJournal::collect();
        $this->assertDatabaseCount('security_incident_windows', 0);
        $this->assertDatabaseCount('security_traffic_minutes', 1);
    }

    public function test_progressive_limit_expires_and_never_extends_to_visitors_sharing_a_network(): void
    {
        foreach ([29, 120, 600] as $duration) {
            for ($n = 0; $n < 9; $n++) {
                $response = $this->hit('/wp-login.php');
                $this->assertSame($n === 8 ? 429 : 404, $response->getStatusCode());
            }
            $this->assertSame((string) $duration, $response->headers->get('Retry-After'));
            if ($duration > 30) {
                $this->assertSame(429, $this->hit('/.env')->getStatusCode());
                // Run the minute collector before simulating a long quiet period.
                $this->travel(60)->seconds();
                TrafficIncidentJournal::collect();
                $this->travel($duration - 61)->seconds();
            } else {
                $this->travel($duration - 1)->seconds();
            }
            $this->assertSame(429, $this->hit('/.env')->getStatusCode());
            $this->assertSame(200, $this->hit('/login')->getStatusCode());
            $this->assertSame(200, $this->hit('/outils')->getStatusCode());
            $this->assertSame(404, $this->hit('/.env', '192.0.2.2')->getStatusCode());
            $this->travel(1)->seconds();
            TrafficIncidentJournal::collect();
        }
        $this->assertSame(404, $this->hit('/.env')->getStatusCode());
        $this->assertDatabaseHas('security_incident_windows', ['escalated' => 1, 'severity' => 3]);
    }

    public function test_review_is_principal_only_and_a_new_minute_cannot_be_acknowledged_by_a_stale_page(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->hit('/outils', status: 503);
        }
        $this->travel(60)->seconds();
        TrafficIncidentJournal::collect();
        $first = DB::table('security_incident_windows')->first();
        $this->assertEquals(4, $first->severity);
        $this->hit('/.env');
        $this->travel(60)->seconds();
        TrafficIncidentJournal::collect();
        $this->app->useStoragePath($this->original);
        config(['admin.guard_traffic' => false]);
        DB::table('account_security_events')->insert([
            'agent_key' => 'traffic', 'action' => 'traffic_limit', 'method' => 'probe',
            'outcome' => 'limited', 'occurred_at' => now('UTC')->subHours(2),
        ]);
        $url = route('admin.security-activity');
        $action = route('admin.security-activity.review', $first->id);
        $this->get($url)->assertRedirect();
        $this->actingAs(User::factory()->delegatedAdmin('manage_users')->create())->get($url)->assertForbidden();
        $this->actingAs(User::factory()->delegatedAdmin('view_security_activity')->create())->get($url)
            ->assertOk()->assertSee('Critique')->assertSee('Dernières minutes signalées')->assertSee('1 alerte antérieure')
            ->assertDontSee('Marquer comme examiné')->assertDontSee('192.0.2.1');
        $this->post($action)->assertForbidden();
        $admin = User::factory()->principalAdmin()->create();
        $this->actingAs($admin)->get(route('admin.security-activity', ['journal' => 'technique', 'activity' => 'review']))
            ->assertOk()->assertSee($url.'#sources', false);
        $this->get($url)->assertOk()->assertSee('Marquer comme examiné')->assertSee('Bilan des 7 derniers jours');
        $this->post($action)->assertRedirect($url.'#sources');
        $this->assertDatabaseHas('security_incident_windows', ['id' => $first->id, 'reviewed_by' => $admin->id]);
        $this->assertSame(1, DB::table('security_incident_windows')->whereNull('reviewed_at')->count());
        $this->get($url.'?etat=ouverts')->assertOk()->assertSee('Marquer comme examiné');
        $this->post(route('admin.security-activity.review', DB::table('security_incident_windows')->max('id')))->assertRedirect($url.'#sources');
        $this->get($url.'?etat=examines')->assertOk()->assertSee('Examiné le');
        $this->get($url.'?etat=ouverts')->assertOk()->assertSee('Aucun incident');
    }

    public function test_report_distinguishes_login_results_server_responses_and_empty_histories(): void
    {
        $this->hit('/.env');
        $this->hit('/admin', status: 200);
        $this->hit('/login', status: 302, login: 'success');
        $this->travel(60)->seconds();
        TrafficIncidentJournal::collect();
        $this->assertDatabaseHas('security_incident_windows', [
            'severity' => 3, 'logins' => 1, 'ok' => 1, 'admin_ok' => 1, 'protected_ok' => 0,
        ]);
        $this->app->useStoragePath($this->original);
        config(['admin.guard_traffic' => false]);
        $this->actingAs(User::factory()->principalAdmin()->create());
        $this->travel(8)->days();
        $this->get(route('admin.security-activity'))->assertOk()
            ->assertSee('En attente du premier relevé automatique')->assertDontSee('Marquer comme examiné');
    }

    public function test_overflow_is_visible_and_minute_totals_still_cover_all_sources(): void
    {
        for ($n = 1; $n <= 40; $n++) {
            $this->hit('/.env', '192.0.2.'.$n);
        }
        $this->travel(60)->seconds();
        TrafficIncidentJournal::collect();
        $this->assertDatabaseCount('security_incident_windows', 32);
        $this->assertDatabaseHas('security_traffic_minutes', ['omitted' => 8, 'probes' => 40]);
    }
}
