<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Services\CloudflareIncidentJournal;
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
