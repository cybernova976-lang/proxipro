<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Services\CloudflareIncidentJournal;
use App\Support\AccountSecurityActivity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class UnifiedSecurityPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-28 06:00:00', 'UTC'));
        config(['admin.principal_admin.email' => 'owner@example.test', 'admin.guard_traffic' => false]);
    }

    private function seedActivity(): void
    {
        $owner = User::factory()->principalAdmin()->create();
        $member = User::factory()->create();
        AccountSecurityActivity::record('login', 'password', 'success', $owner->id);
        AccountSecurityActivity::record('login', 'password', 'success', $member->id);
        AccountSecurityActivity::record('login', 'password', 'invalid', $member->id);
        AccountSecurityActivity::record('login', 'password', 'invalid', $owner->id);
        AccountSecurityActivity::record('login', 'google', 'cancelled', $member->id);
        foreach (['monitor' => 9, 'google' => 14] as $agent => $hits) {
            DB::table('account_security_events')->insert([
                'method' => 'tools', 'action' => 'exploration', 'outcome' => 'visit',
                'agent_key' => $agent, 'hit_count' => $hits, 'occurred_at' => now('UTC'),
            ]);
        }
        $this->actingAs($owner);
    }

    private function seedIncidents(): void
    {
        foreach (['d' => 10, 'e' => 9] as $source => $minutes) {
            $at = now('UTC')->subMinutes($minutes);
            DB::table('security_incident_windows')->insert([
                'source' => str_repeat($source, 24), 'minute' => intdiv($at->timestamp, 60),
                'first_seen' => $at, 'last_seen' => $at, 'errors' => 6, 'severity' => 4,
            ]);
        }
        (new CloudflareIncidentJournal)->import(array_map(fn ($id) => [
            'datetime' => now('UTC')->subMinutes($id)->toIso8601ZuluString(),
            'rayName' => sprintf('%016x', $id), 'action' => 'block', 'source' => 'firewallCustom',
            'clientRequestHTTPHost' => 'www.prokejem.fr', 'clientRequestPath' => '/.env',
        ], range(1, 7)));
    }

    public function test_tabs_open_the_relevant_dashboard_section_for_filters_and_settings(): void
    {
        $this->actingAs(User::factory()->principalAdmin()->create());
        $url = route('admin.security-activity');
        $page = $this->get($url)->assertOk()->assertSee('data-start="apercu"', false);
        foreach (['apercu', 'sources', 'comptes', 'security-settings'] as $id) {
            $page->assertSee('href="#'.$id.'" id="tab-'.$id.'"', false);
            $this->assertSame(1, substr_count($page->getContent(), 'id="'.$id.'"'));
        }
        $this->get($url.'?origine=cloudflare')->assertOk()->assertSee('data-start="sources"', false);
        $this->get($url.'?login_page=1')->assertOk()->assertSee('data-start="comptes"', false);
        $this->withSession(['factor_message' => 'Enregistré'])->get($url)
            ->assertOk()->assertSee('data-start="security-settings"', false);
    }

    public function test_counter_panels_only_serve_the_requested_events_and_keep_access_control(): void
    {
        $this->seedActivity();
        $headers = ['X-Security-Panel' => '1'];
        $url = route('admin.security-activity.journal', ['journal' => 'technique', 'activity' => 'robots']);
        $this->get($url, $headers)->assertOk()->assertHeader('X-Security-Panel', '1')
            ->assertSee('Répartition des robots')->assertSee('data-robot-chart', false)
            ->assertDontSee('Comptes et connexions')->assertDontSee('security-email-search')
            ->assertDontSee('security-events')->assertDontSee('class="admin-tabs"', false)
            ->assertViewHas('technicalEvents', fn ($list) => $list->sum('hits') === 14);
        $this->get($url)->assertOk()->assertDontSee('Comptes et connexions');
        $this->getJson(route('admin.security-activity'), ['X-Security-Panel' => 'robots', 'X-Robot-Version' => 'old'])
            ->assertOk()->assertJsonPath('robotUpdate.counts.robots', 14)->assertJsonPath('summary.robots', 14);
        foreach (['success' => 1, 'failures' => 2] as $outcome => $count) {
            $this->get(route('admin.security-activity.journal', ['action' => 'login', 'outcome' => $outcome]), $headers)
                ->assertOk()->assertHeader('X-Security-Panel', '1')->assertViewHas('eventCount', $count)
                ->assertSee('security-events')->assertDontSee('Journal technique')->assertDontSee('data-robot-chart');
        }
        $this->actingAs(User::factory()->delegatedAdmin('view_stats')->create())->get($url, $headers)->assertForbidden();
    }

    public function test_dashboard_order_and_live_counter_links_match_their_journals(): void
    {
        $this->seedActivity();
        $url = route('admin.security-activity');
        $page = $this->get($url)->assertOk()->assertSeeInOrder([
            'class="security-summary"', 'Membres en ligne', 'Connexions réussies', 'Connexions non abouties',
            'Robots en ligne', 'Bilan des 7 derniers jours', 'Journal des incidents',
            'Activité des comptes', 'Paramètres de sécurité', 'Double authentification et appareils',
            'Notifications de sécurité', 'Alertes hors connexion',
        ], false);
        $page->assertSee('data-robots-online>1<', false)->assertDontSee('data-summary-count="robots"', false);
        $this->getJson($url)->assertOk()->assertJsonPath('summary.logins', 1)
            ->assertJsonPath('summary.attempts', 2)->assertJsonPath('summary.robots', 14)
            ->assertJsonPath('summary.checks', 9);
        foreach (['success' => 1, 'failures' => 2] as $outcome => $count) {
            $link = route('admin.security-activity.journal', ['action' => 'login', 'outcome' => $outcome]);
            $page->assertSee($link);
            $this->get($link)->assertOk()->assertViewHas('eventCount', $count)
                ->assertDontSee('Bilan des 7 derniers jours')->assertDontSee('Paramètres de sécurité');
        }
        $link = route('admin.security-activity.journal', ['journal' => 'technique', 'activity' => 'robots']);
        $page->assertSee($link);
        $this->get($link)->assertOk()->assertSee('Répartition des robots')
            ->assertViewHas('technicalEvents', fn ($list) => $list->sum('hits') === 14)
            ->assertDontSee('Journal des incidents')->assertDontSee('Paramètres de sécurité')
            ->assertDontSee('class="admin-tabs"', false);
        $this->actingAs(User::factory()->delegatedAdmin('manage_users')->create())->get($link)->assertForbidden();
        $this->actingAs(User::factory()->delegatedAdmin('view_security_activity')->create())->get($link)->assertOk();
    }

    public function test_only_live_robot_card_expires_and_counts_each_type_once_across_pages(): void
    {
        $this->seedActivity(); // Fourteen Google hits and nine technical checks.
        $url = route('admin.security-activity');
        $presence = ['X-Security-Panel' => 'presence'];
        $journal = ['X-Security-Panel' => 'robots', 'X-Robot-Version' => 'old'];
        foreach ([
            ['google', 3, 10], ['bing', 2, 59], ['other', 4, 25], ['other', 5, 30],
            ['apple', 7, 60], ['internal', 6, 0], ['direct', 10, 0], ['traffic', 1, 0],
        ] as [$agent, $hits, $age]) {
            DB::table('account_security_events')->insert([
                'method' => 'public_page', 'action' => $agent === 'traffic' ? 'traffic_limit' : 'exploration',
                'outcome' => 'visit', 'agent_key' => $agent, 'hit_count' => $hits,
                'occurred_at' => now('UTC')->subSeconds($age),
            ]);
        }
        $this->get($url)->assertOk()->assertSee('data-robots-online>3<', false)
            ->assertSee('Robots détectés sur les 60 dernières secondes')->assertSee('Googlebot à 09:00:00');
        $this->getJson($url, $presence)->assertOk()->assertJsonPath('onlineRobots', 3)
            ->assertJsonPath('activeRobots', ['Googlebot à 09:00:00', 'Robot non identifié à 08:59:35', 'Bingbot à 08:59:01'])
            ->assertJsonMissingPath('robotUpdate')->assertHeader('Cache-Control', 'no-store, private');
        $this->travel(1)->seconds();
        $this->getJson($url, $presence)->assertOk()->assertJsonPath('onlineRobots', 2);
        $this->travel(59)->seconds();
        $this->getJson($url, $presence)->assertOk()->assertJsonPath('onlineRobots', 0)->assertJsonPath('activeRobots', []);
        $this->get($url)->assertOk()->assertSee('data-robots-online>0<', false);
        $this->getJson($url, $journal)->assertOk()
            ->assertJsonPath('robotUpdate.counts.all', 61)
            ->assertJsonPath('robotUpdate.counts.robots', 35)
            ->assertJsonPath('robotUpdate.counts.checks', 15)
            ->assertJsonPath('robotUpdate.counts.review', 1);
        $this->get(route('admin.security-activity.journal', ['journal' => 'technique', 'activity' => 'robots']))
            ->assertOk()->assertViewHas('distribution', fn ($stats) => $stats['total'] === 35);
        AccountSecurityActivity::visit('tools', 'other');
        $this->getJson($url, $presence)->assertOk()->assertJsonPath('onlineRobots', 1);
    }

    public function test_latest_group_first_even_before_older_critical_sources_and_history_is_paged(): void
    {
        $this->seedIncidents();
        $this->actingAs(User::factory()->principalAdmin()->create());
        $url = route('admin.security-activity');
        $this->get(route('admin.security-activity.incidents', ['origine' => 'cloudflare', 'etat' => 'ouverts', 'page' => 2]))
            ->assertRedirect($url.'?origine=cloudflare&etat=ouverts&incident_page=2#sources');
        $page = $this->get($url)->assertOk()->assertSeeInOrder(['Accès à des fichiers protégés', 'Erreurs serveur répétées']);
        $groups = $page->viewData('incidents')['incidents'];
        $this->assertSame(2, $groups->total());
        $cloud = $groups->first();
        $this->assertFalse($cloud->expanded);
        $this->assertSame(7, $cloud->details->total());
        $this->assertCount(5, $cloud->details);
        $this->assertSame(2, $groups->last()->details->total());
        $this->assertSame(['e', 'd'], $groups->last()->details->map(fn ($row) => $row->source[0])->all());
        $next = $this->get($cloud->details->nextPageUrl())->assertOk()->viewData('incidents')['incidents']->first();
        $this->assertTrue($next->expanded);
        $this->assertSame(['2026-12-28 05:54:00', '2026-12-28 05:53:00'], $next->details->pluck('occurred_at')->all());
    }
}
