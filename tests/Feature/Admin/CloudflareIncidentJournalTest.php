<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Services\CloudflareIncidentJournal;
use App\Support\BlockedRequestChart;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class CloudflareIncidentJournalTest extends TestCase
{
    use RefreshDatabase;

    private string $url;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-27 09:00:00', 'UTC'));
        config([
            'admin.principal_admin.email' => 'owner@example.test',
            'admin.guard_traffic' => false,
            'services.cloudflare_security.zone' => str_repeat('a', 32),
            'services.cloudflare_security.token' => 'secret-for-test',
        ]);
        Http::preventStrayRequests();
        $this->url = route('admin.security-activity');
    }

    private function event(int $id = 1, array $changes = []): array
    {
        return $changes + [
            'datetime' => now('UTC')->subMinutes(7)->toIso8601ZuluString(),
            'rayName' => sprintf('%016x', $id), 'action' => 'block', 'source' => 'firewallCustom',
            'ruleId' => 'rule-private', 'clientRequestHTTPHost' => 'www.prokejem.fr',
            'clientRequestPath' => '/.env.secret-path', 'clientIP' => '192.0.2.27',
            'clientRequestQuery' => 'password=secret-example',
        ];
    }

    private function api(array $events): array
    {
        return ['data' => ['viewer' => ['zones' => [['firewallEventsAdaptive' => $events]]]], 'errors' => null];
    }

    public function test_hourly_blocks_count_requests_at_both_layers_without_counting_checks_or_repeated_rules(): void
    {
        $this->travelTo(Carbon::parse('2026-12-28 13:15:29', 'UTC'));
        $at = static fn ($value) => ['datetime' => Carbon::parse($value, 'UTC')->toIso8601ZuluString()];
        $midnight = $at('2026-12-27 21:15:00');
        (new CloudflareIncidentJournal)->import([
            $this->event(1, $midnight), $this->event(1, $midnight + ['ruleId' => 'second-rule']),
            $this->event(2, $midnight + ['action' => 'connectionclose']),
            $this->event(3, $midnight + ['action' => 'managed_challenge']),
            $this->event(4, $at('2026-12-27 13:14:59')), $this->event(5, $at('2026-12-27 13:15:00')),
            $this->event(6, $at('2026-12-28 13:15:00')), $this->event(7, $at('2026-12-28 13:14:59')),
        ]);
        DB::table('security_cloudflare_sync')->where('id', 1)->update([
            'through' => now('UTC')->subMinutes(4), 'succeeded_at' => now('UTC')->subMinutes(2),
        ]);
        foreach (['2026-12-27 21:15' => 6, '2026-12-27 21:59' => 2, '2026-12-27 13:14' => 52,
            '2026-12-27 13:15' => 3, '2026-12-28 13:14' => 5, '2026-12-28 13:15' => 98] as $when => $count) {
            DB::table('security_traffic_minutes')->insert([
                'minute' => intdiv(Carbon::parse($when, 'UTC')->timestamp, 60), 'blocked' => $count,
                'probes' => 10, 'refusals' => 9, 'escalated' => 2, 'errors' => 12,
            ]);
        }
        $this->actingAs(User::factory()->delegatedAdmin('view_security_activity')->create());
        $url = route('admin.security-activity.journal', ['journal' => 'technique', 'activity' => 'robots']);
        $page = $this->get($url, ['X-Security-Panel' => '1'])->assertOk()
            ->assertSeeInOrder(['Passages des robots', 'Requêtes bloquées', 'Répartition des robots'])
            ->assertSee('28/12 · 00:00 – 01:00 · 10 requêtes bloquées · Cloudflare 2 · Prokejem 8')
            ->assertDontSee('second-rule')->assertDontSee('0000000000000001');
        $chart = $page->viewData('blockedTrend');
        $this->assertSame(4, $chart['cloudflare']);
        $this->assertSame(16, $chart['prokejem']);
        $this->assertSame(20, $chart['total']);
        $this->assertSame(20, array_sum(array_column($chart['points'], 'count')));
        $this->assertSame(4, $chart['points'][0]['count']);
        $this->assertSame(6, $chart['points'][24]['count']);
        $this->assertSame(10, $chart['points'][$chart['peak']]['count']);
        $this->assertSame(4, $chart['coverage']);
        $this->assertDatabaseCount('security_cloudflare_events', 8);
        $this->get($url.'&robot=google')->assertOk()->assertDontSee('data-blocked-trend', false);
        $this->get($url.'&account='.auth()->id())->assertOk()->assertDontSee('data-blocked-trend', false);
        Http::assertNothingSent();
    }

    public function test_weekly_groups_show_the_real_hour_and_second_and_the_chart_opens_that_exact_interval(): void
    {
        $this->travelTo(Carbon::parse('2026-12-29 04:13:45', 'UTC'));
        $this->actingAs(User::factory()->principalAdmin()->create());
        $site = ['clientRequestPath' => '/test', 'source' => 'firewallManaged'];
        $events = [];
        for ($i = 1; $i <= 125; $i++) {
            $events[] = $this->event($i, $site + ['datetime' => $i === 125 ? '2026-12-28T21:55:53Z' : '2026-12-27T19:09:53Z']);
        }
        for ($i = 1; $i <= 133; $i++) {
            $events[] = $this->event($i + 125, ['datetime' => $i <= 14 ? '2026-12-29T02:36:47Z' : '2026-12-27T19:09:53Z']);
        }
        $events[] = $this->event(126, ['datetime' => '2026-12-29T02:36:47Z', 'ruleId' => 'another-rule']);
        $events[] = $this->event(259, ['datetime' => '2026-12-29T02:36:47Z', 'action' => 'challenge']);
        (new CloudflareIncidentJournal)->import($events);
        foreach (['2026-12-29 02:36:52' => 3, '2026-12-29 03:00:00' => 1] as $at => $count) {
            $minute = intdiv(Carbon::parse($at, 'UTC')->timestamp, 60);
            DB::table('security_traffic_minutes')->insert(['minute' => $minute, 'blocked' => $count]);
            DB::table('security_incident_windows')->insert([
                'minute' => $minute, 'source' => str_repeat('c', 24), 'first_seen' => $at, 'last_seen' => $at,
                'severity' => 2, 'blocked' => $count, 'requests' => $count,
            ]);
        }
        $weekly = $this->get($this->url)->assertOk()
            ->assertSee('125 requêtes bloquées sur 7 jours')->assertSee('1 blocage le 29/12 · 00:00 – 01:00')
            ->assertSee('133 requêtes bloquées sur 7 jours')->assertSee('14 blocages le 29/12 · 05:00 – 06:00')
            ->assertSee('Marquer cette ligne comme examinée')->assertDontSee('another-rule')->viewData('incidents');
        $this->assertEquals(258, $weekly['edge']->blocked);
        $cf = $weekly['incidents']->firstWhere('kind', 'cf-block-config-custom');
        $this->assertSame(2, $cf->details->total());
        $this->assertEquals(15, $cf->details->first()->signals);
        $this->assertEquals(14, $cf->details->first()->requests);
        $this->assertEquals(14, $cf->details->first()->hourly);
        $chart = BlockedRequestChart::make(now('UTC'));
        $points = collect($chart['points'])->where('date', '29/12')->keyBy('hour');
        foreach (['00', '05'] as $hour) {
            $point = $points[$hour];
            $this->assertSame($hour === '00' ? 1 : 17, $point['count']);
            $view = $this->get($point['url'])->assertOk()->assertSee('data-start="sources"', false)
                ->assertSee('Revoir les 7 jours')->assertDontSee('27/12 à 22:09:53')->viewData('incidents');
            $this->assertSame([$point], $view['slice']['points']);
            $this->assertEquals(258, $view['edge']->blocked);
            $this->assertEquals($point['cloudflare'], $view['incidents']->where('origin', 'cloudflare')->sum('requests'));
            $this->assertEquals((int) $point['prokejem'], $view['incidents']->where('origin', 'prokejem')->sum('blocked'));
        }
        $this->assertSame(0, DB::table('security_cloudflare_events')->whereNotNull('reviewed_at')->count());
        $period = $view['period'];
        $local = $view['incidents']->firstWhere('origin', 'prokejem')->details->first();
        $this->post(route('admin.security-activity.review', [$local->ticket] + $period))->assertRedirect();
        $this->assertSame(1, DB::table('security_incident_windows')->whereNotNull('reviewed_at')->count());
        $oldTicket = $cf->details->last()->ticket;
        $this->post(route('admin.security-activity.cloudflare.review', [$oldTicket] + $period))->assertNotFound();
        $ticket = $cf->details->first()->ticket;
        $this->post(route('admin.security-activity.cloudflare.review', [$ticket] + $period))->assertRedirect($points['05']['url']);
        $this->assertSame(15, DB::table('security_cloudflare_events')->whereNotNull('reviewed_at')->count());
        Http::assertNothingSent();
    }

    public function test_review_of_one_second_never_includes_other_seconds_or_late_imports(): void
    {
        $collector = new CloudflareIncidentJournal;
        $collector->import([$this->event(1), $this->event(2), $this->event(3, ['datetime' => '2026-12-27T08:53:01Z'])]);
        $this->actingAs(User::factory()->principalAdmin()->create());
        $group = $this->get($this->url)->assertOk()->viewData('incidents')['incidents']->first();
        $row = $group->details->last();
        $this->assertEquals(2, $row->requests);
        $this->assertEquals(3, $row->hourly);
        $collector->import([$this->event(4)]);
        $this->post(route('admin.security-activity.cloudflare.review', $row->ticket), ['portee' => 'instant'])->assertRedirect();
        $this->assertSame(2, DB::table('security_cloudflare_events')->whereNotNull('reviewed_at')->count());
        $this->get($this->url)->assertOk()->assertSee('Examen partiel')->assertSee('Nouvelle activité à examiner');
        $this->post(route('admin.security-activity.cloudflare.review', $group->details->first()->ticket), ['portee' => 'instant'])
            ->assertRedirect();
        $this->get($this->url.'?etat=ouverts')->assertOk()->assertSee('27/12 à 11:53:00')->assertDontSee('27/12 à 11:53:01');
        $this->get($this->url.'?etat=examines')->assertOk()->assertSee('27/12 à 11:53:01')->assertDontSee('27/12 à 11:53:00');
        $this->getJson($this->url.'?debut=2026-12-27T11:00')->assertUnprocessable();
        $this->getJson($this->url.'?debut=2026-12-27T10:59&fin=2026-12-27T12:00')->assertUnprocessable();
    }

    public function test_a_second_rule_in_the_next_hour_does_not_add_a_request_to_a_partial_window(): void
    {
        $this->travelTo(Carbon::parse('2026-12-29 04:13:45', 'UTC'));
        $this->actingAs(User::factory()->delegatedAdmin('view_security_activity')->create());
        (new CloudflareIncidentJournal)->import([
            $this->event(1, ['datetime' => '2026-12-28T04:12:59Z']),
            $this->event(1, ['datetime' => '2026-12-28T04:13:00Z', 'source' => 'firewallManaged']),
            $this->event(2, ['datetime' => '2026-12-28T04:13:00Z']),
            $this->event(3, ['datetime' => '2026-12-29T03:59:59Z']),
            $this->event(3, ['datetime' => '2026-12-29T04:00:00Z', 'ruleId' => 'second-rule']),
            $this->event(4, ['datetime' => '2026-12-29T04:12:59Z']),
            $this->event(5, ['datetime' => '2026-12-29T04:13:00Z']),
        ]);
        $chart = BlockedRequestChart::make(now('UTC'));
        $this->assertSame(3, $chart['total']);
        foreach ([0, 23, 24] as $index) {
            $point = $chart['points'][$index];
            $this->assertSame(1, $point['count']);
            $view = $this->get($point['url'])->assertOk()->assertDontSee('Marquer cette ligne')
                ->assertDontSee('Valider ce groupe')->viewData('incidents');
            $this->assertSame([$point], $view['slice']['points']);
            $this->assertEquals(1, $view['incidents']->sum('requests'));
        }
    }

    public function test_block_chart_refreshes_independently_and_distinguishes_missing_readings_from_zeros(): void
    {
        $this->actingAs(User::factory()->delegatedAdmin('view_security_activity')->create());
        $url = route('admin.security-activity');
        $robots = $url.'?journal=technique&activity=robots';
        $page = $this->get($robots)->assertOk()->assertSee('En attente des premiers relevés de blocage');
        $chart = $page->viewData('blockedTrend');
        $this->assertCount(24, $chart['points']);
        $this->assertNull($chart['cloudflare']);
        $this->assertNull($chart['prokejem']);
        $headers = ['X-Security-Panel' => 'robots', 'X-Robot-Version' => $page->viewData('distribution')['version'],
            'X-Robot-Trend' => $page->viewData('trend')['version'], 'X-Blocked-Trend' => $chart['version']];
        $this->getJson($url, $headers)->assertOk()->assertJsonPath('blockedTrend', null);
        DB::table('security_traffic_minutes')->insert(['minute' => intdiv(now()->timestamp, 60) - 1, 'blocked' => 0]);
        $updated = BlockedRequestChart::make(now('UTC'));
        $this->assertSame(0, $updated['prokejem']);
        $this->assertNull($updated['cloudflare']);
        (new CloudflareIncidentJournal)->import([$this->event(9)]);
        $this->getJson($url, $headers)->assertOk()->assertJsonPath('robotUpdate', [])->assertJsonPath('robotTrend', null)
            ->assertJsonPath('blockedTrend', fn ($html) => str_contains($html, '1 requête bloquée · Cloudflare 1 · Prokejem 0'));
        $this->getJson($url, ['X-Security-Panel' => 'presence'])->assertOk()->assertJsonMissingPath('blockedTrend');
        DB::table('security_cloudflare_events')->update(['request_key' => null]);
        DB::table('security_cloudflare_sync')->where('id', 1)->update(['error' => 'network']);
        $this->get($robots)->assertOk()->assertSee('Les anciens relevés')->assertSee('Échec de la dernière synchronisation');
        Http::assertNothingSent();
    }

    public function test_rereading_the_day_recovers_request_keys_without_changing_reviewed_events(): void
    {
        $at = now('UTC')->subHours(17)->subSecond();
        $events = [
            $this->event(9, ['datetime' => $at->toIso8601ZuluString()]),
            $this->event(9, ['datetime' => $at->copy()->addSecond()->toIso8601ZuluString(), 'ruleId' => 'second-rule']),
        ];
        (new CloudflareIncidentJournal)->import($events);
        DB::table('security_cloudflare_events')->update(['request_key' => null, 'reviewed_at' => now('UTC')]);
        DB::table('security_cloudflare_sync')->where('id', 1)->update(['through' => now('UTC')->subMinutes(5)]);
        $this->assertSame(2, BlockedRequestChart::make(now('UTC'))['total']);
        Http::fake(['api.cloudflare.com/*' => Http::response($this->api($events))]);
        $this->artisan('security:sync-cloudflare --refresh-day')->assertSuccessful();
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request['variables']['filter']['datetime_geq'] === now('UTC')->subDay()->toIso8601ZuluString());
        $this->assertDatabaseCount('security_cloudflare_events', 2);
        $this->assertSame(2, DB::table('security_cloudflare_events')->whereNotNull('reviewed_at')->count());
        $chart = BlockedRequestChart::make(now('UTC'));
        $this->assertFalse($chart['legacy']);
        $this->assertSame(1, $chart['total']);
        $this->assertSame('18', $chart['points'][$chart['peak']]['hour']);
    }

    public function test_collection_is_scoped_deduplicated_and_keeps_raw_values_out_of_the_database_and_view(): void
    {
        $events = [
            $this->event(), $this->event(),
            $this->event(2, ['action' => 'managed_challenge', 'clientRequestPath' => '/admin/secret']),
            $this->event(3, ['action' => 'managed_challenge_interactive_solved']),
            $this->event(4, ['clientRequestHTTPHost' => 'unrelated.example']),
            $this->event(5, ['datetime' => now('UTC')->subDays(8)->toIso8601ZuluString()]),
            $this->event(6, ['source' => 'rateLimit', 'clientRequestPath' => '/login']),
        ];
        Http::fake(['api.cloudflare.com/*' => Http::response($this->api($events))]);
        $this->artisan('security:sync-cloudflare')->assertSuccessful();
        Http::assertSentCount(7);
        Http::assertSent(fn ($r) => $r->url() === 'https://api.cloudflare.com/client/v4/graphql'
            && $r->hasHeader('Authorization', 'Bearer secret-for-test')
            && $r['variables']['zone'] === str_repeat('a', 32)
            && ! str_contains($r['query'], 'clientIP') && ! str_contains($r['query'], 'clientRequestQuery'));
        $this->travel(5)->minutes();
        $this->artisan('security:sync-cloudflare')->assertSuccessful();
        Http::assertSentCount(8);
        $this->assertDatabaseCount('security_cloudflare_events', 3);
        $this->assertDatabaseHas('security_cloudflare_events', ['action' => 'block', 'service' => 'rate', 'area' => 'auth']);
        $this->assertDatabaseHas('security_cloudflare_events', ['action' => 'challenge', 'area' => 'admin']);
        $this->assertDatabaseCount('security_incident_windows', 0);
        $this->actingAs(User::factory()->principalAdmin()->create());
        $page = $this->get($this->url)->assertOk()->assertSee('Contrôle du navigateur')
            ->assertSee('Accès à des fichiers protégés')->assertDontSee('Adresses techniques · Règle personnalisée')->assertSee('Limitation de trafic')->assertSee('Dernière synchronisation')
            ->assertSee('Importer les événements')->assertSee('Trafic bloqué');
        Http::assertSentCount(8);
        foreach (['secret-for-test', '192.0.2.27', 'secret-example', 'secret-path', 'rule-private', '0000000000000001', '/admin/secret'] as $private) {
            $page->assertDontSee($private);
            $this->assertStringNotContainsString($private, DB::table('security_cloudflare_events')->get()->toJson());
        }
    }

    public function test_new_activity_and_reviews_are_independent_across_origins_and_permissions(): void
    {
        $collector = new CloudflareIncidentJournal;
        $collector->import([$this->event()]);
        $ticket = DB::table('security_cloudflare_events')->value('id');
        $minute = intdiv(now()->timestamp, 60) - 6;
        DB::table('security_traffic_minutes')->insert(['minute' => $minute, 'errors' => 6]);
        DB::table('security_incident_windows')->insert([
            'source' => str_repeat('d', 24), 'minute' => $minute, 'first_seen' => now('UTC')->subMinutes(6),
            'last_seen' => now('UTC')->subMinutes(6), 'errors' => 6, 'severity' => 4,
        ]);
        $review = route('admin.security-activity.cloudflare.review', $ticket);
        $this->get($this->url)->assertRedirect();
        $this->actingAs(User::factory()->delegatedAdmin('manage_users')->create())->get($this->url)->assertForbidden();
        $this->actingAs(User::factory()->delegatedAdmin('view_security_activity')->create())->get($this->url)
            ->assertOk()->assertSeeInOrder(['Erreurs serveur répétées', 'Accès à des fichiers protégés'])
            ->assertDontSee('Importer les événements')->assertDontSee('Marquer comme examiné');
        $this->post($review)->assertForbidden();
        $this->post(route('admin.security-activity.cloudflare.import'))->assertForbidden();
        $this->actingAs(User::factory()->principalAdmin()->create());
        $this->get($this->url.'?origine=cloudflare')->assertOk()->assertSee('Trafic bloqué')->assertDontSee('Erreurs serveur répétées');
        $this->get($this->url.'?origine=prokejem')->assertOk()->assertDontSee('Trafic bloqué')->assertSee('Erreurs serveur répétées');
        $this->getJson($this->url.'?origine=invalid')->assertUnprocessable();
        $collector->import([$this->event(2)]);
        $this->post($review.'?origine=cloudflare')->assertRedirect($this->url.'?origine=cloudflare#sources');
        $collector->import([$this->event()]);
        $this->assertSame(1, DB::table('security_cloudflare_events')->whereNull('reviewed_at')->count());
        $this->assertSame(1, DB::table('security_incident_windows')->whereNull('reviewed_at')->count());
        $this->get($this->url.'?origine=cloudflare&etat=ouverts')->assertSee('Nouvelle activité à examiner');
        $this->post(route('admin.security-activity.cloudflare.review', DB::table('security_cloudflare_events')->max('id')))->assertRedirect();
        $this->get($this->url.'?etat=examines')->assertSee('Trafic bloqué')->assertDontSee('Erreurs serveur répétées');
        $this->get($this->url.'?etat=ouverts')->assertDontSee('Trafic bloqué')->assertSee('Erreurs serveur répétées');
    }

    public function test_only_earlier_threshold_alerts_appear_in_prokejem_history_without_inventing_sources_or_review_states(): void
    {
        $this->actingAs(User::factory()->principalAdmin()->create());
        DB::table('security_traffic_minutes')->insert(['minute' => intdiv(now()->timestamp, 60) - 60]);
        foreach ([61 => 'all', 65 => 'probe', 60 => 'login_read', 3000 => 'auth_write'] as $minutes => $method) {
            DB::table('account_security_events')->insert([
                'agent_key' => 'traffic', 'action' => 'traffic_limit', 'method' => $method,
                'outcome' => 'limited', 'occurred_at' => now('UTC')->subMinutes($minutes),
            ]);
        }
        foreach (['', '?origine=prokejem'] as $suffix) {
            $this->get($this->url.$suffix)->assertOk()->assertSee('2 alertes antérieures')
                ->assertSeeInOrder(['Historique', '27/12 à 10:59:00', 'Ensemble du site', '27/12 à 10:55:00', 'Adresses techniques protégées'])
                ->assertDontSee('Pages de connexion et d’inscription')->assertDontSee('Formulaires de sécurité')
                ->assertDontSee('Marquer comme examiné')->assertDontSee('Aucun incident pour cette sélection');
        }
        foreach (['origine=cloudflare', 'etat=ouverts', 'etat=examines'] as $filter) {
            $this->get($this->url.'?'.$filter)->assertOk()->assertDontSee('Limitations de trafic avant le suivi détaillé');
        }
        $this->assertDatabaseCount('security_incident_windows', 0);
    }

    public function test_missing_credentials_partial_data_and_api_failures_never_erase_history_or_report_a_false_zero(): void
    {
        $service = new CloudflareIncidentJournal;
        $this->actingAs(User::factory()->principalAdmin()->create());
        Http::fakeSequence()
            ->push(['data' => ['viewer' => ['zones' => []]]])
            ->push(['errors' => [['message' => 'sensitive info']]])
            ->push([], 429)
            ->push($this->api([['datetime' => 'bad'], $this->event()]))
            ->whenEmpty(Http::response($this->api([])));
        $this->assertSame('denied', $service->sync());
        $this->get($this->url.'?origine=cloudflare')->assertSee('Accès refusé')->assertSee('Aucun relevé');
        $this->assertSame('response', $service->sync());
        $this->get($this->url)->assertDontSee('sensitive info');
        $this->assertSame('limited', $service->sync());
        $this->assertSame('partial', $service->sync());
        $this->travel(16)->minutes();
        $this->get($this->url)->assertSee('Synchronisation en retard')->assertSee('Relevé partiel')->assertSee('Trafic bloqué');
        config(['services.cloudflare_security.token' => '']);
        $this->assertSame('unconfigured', $service->sync());
        $this->get($this->url)->assertSee('Synchronisation automatique non configurée')->assertSee('Trafic bloqué');
        $this->travel(8)->days();
        $service->sync();
        $this->assertDatabaseCount('security_cloudflare_events', 0);
    }

    public function test_import_requires_a_valid_json_file_and_reuses_the_same_minimal_event_storage(): void
    {
        config(['services.cloudflare_security.token' => null]);
        $endpoint = route('admin.security-activity.cloudflare.import');
        $this->actingAs(User::factory()->principalAdmin()->create());
        $upload = fn ($contents) => ['export' => UploadedFile::fake()->createWithContent('events.json', $contents)];
        $this->post($endpoint, $upload('invalid'))->assertSessionHasErrors('export');
        $this->post($endpoint, $upload(json_encode([$this->event(2, ['action' => 'allow'])])))->assertSessionHasErrors('export');
        foreach ([$this->event(), [$this->event()]] as $events) {
            $this->post($endpoint, $upload(json_encode($events)))->assertRedirect($this->url.'?origine=cloudflare#sources');
        }
        $this->get($this->url)->assertOk()->assertSee('Dernier import manuel')->assertSee('Trafic bloqué');
        $this->assertDatabaseCount('security_cloudflare_events', 1);
    }
}
