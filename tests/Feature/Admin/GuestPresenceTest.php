<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Services\GuestPresence;
use App\Services\UsageAnalytics;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class GuestPresenceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->freezeTime();
        config(['admin.guard_traffic' => false]);
        $this->withCredentials()->withHeader('User-Agent', 'Mozilla/5.0 Chrome/133.0');
    }

    private function signal(string $tab, string $page = 'homepage', int $sequence = 1, bool $active = true): array
    {
        return ['tab_id' => $tab, 'page' => $page, 'sequence' => $sequence, 'active' => $active];
    }

    public function test_visible_tabs_count_once_per_session_and_late_heartbeats_cannot_restore_a_closed_tab(): void
    {
        $url = route('guest-presence.store');
        $this->withCookie(config('session.cookie'), Str::random(40));
        $a = (string) Str::uuid();
        $b = (string) Str::uuid();
        $this->postJson($url, $this->signal($a))->assertNoContent();
        $this->travel(2)->seconds();
        $this->postJson($url, $this->signal($b, 'tools.index'))->assertNoContent();
        $this->assertSame([['label' => 'Prokejem Outils', 'count' => 1]], GuestPresence::snapshot()['pages']);
        $this->postJson($url, $this->signal($b, 'tools.index', 3, false))->assertNoContent();
        $this->postJson($url, $this->signal($b, 'tools.index', 2))->assertNoContent();
        $this->assertSame([['label' => 'Accueil', 'count' => 1]], GuestPresence::snapshot()['pages']);
        $this->postJson($url, $this->signal($a, 'homepage', 2, false))->assertNoContent();
        $this->assertSame(0, GuestPresence::snapshot()['count']);
        $this->postJson($url, $this->signal($a, 'homepage', 3))->assertNoContent();
        $this->travel(44)->seconds();
        $this->assertSame(1, GuestPresence::snapshot()['count']);
        $this->travel(1)->seconds();
        $this->assertSame(0, GuestPresence::snapshot()['count']);
    }

    public function test_only_aggregate_page_labels_are_returned_to_authorised_admins(): void
    {
        foreach (['homepage', 'ads.show', 'homepage'] as $page) {
            $id = Str::random(40);
            $this->withCookie(config('session.cookie'), $id)->postJson(route('guest-presence.store'),
                $this->signal((string) Str::uuid(), $page))->assertNoContent();
        }
        $this->assertSame([['label' => 'Accueil', 'count' => 2], ['label' => 'Détail d’une annonce', 'count' => 1]],
            GuestPresence::snapshot()['pages']);
        $this->assertStringNotContainsString($id, DB::table('guest_presence_leases')->get()->toJson());
        $this->withCookie(config('session.cookie'), Str::random(40));
        $url = route('admin.security-activity');
        $headers = ['X-Security-Panel' => 'visitors'];
        $this->actingAs(User::factory()->delegatedAdmin('view_stats')->create())->getJson($url, $headers)->assertForbidden();
        $this->actingAs(User::factory()->delegatedAdmin('view_security_activity')->create());
        $this->get($url)->assertOk()->assertSeeInOrder(['Visiteurs en ligne', 'Membres en ligne', 'Pages consultées en direct'])
            ->assertSee('data-guest-count>3<', false)->assertDontSee('data-guest-presence=', false);
        $response = $this->getJson($url, $headers)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('guestSessions', 3);
        $this->assertSame(['guestSessions', 'pagesHtml', 'checkedAt'], array_keys($response->json()));
        $this->assertStringContainsString('Détail d’une annonce', $response->json('pagesHtml'));
        $this->assertStringNotContainsString(hash('sha256', $id), $response->getContent());
    }

    public function test_only_public_pages_emit_their_route_key_and_preferences_are_respected(): void
    {
        foreach (['homepage', 'tools.index', 'tools.pdf-form', 'login', 'register', 'employment.index', 'providers.index', 'services.index', 'ads.index', 'demand.create', 'public.provider-offers', 'landing.alternative', 'legal.cookies'] as $key) {
            $this->get(route($key).'?q=private')->assertOk()->assertSee('data-guest-presence="'.$key.'"', false);
        }
        $this->get(route('tools.index'), ['DNT' => '1'])->assertOk()->assertDontSee('guest-presence.js');
        $this->actingAs(User::factory()->create())->get(route('tools.index'))->assertOk()->assertDontSee('guest-presence.js');
    }

    public function test_members_bots_opt_outs_and_private_data_are_excluded(): void
    {
        $url = route('guest-presence.store');
        $data = $this->signal((string) Str::uuid());
        foreach (['admin.security-activity', 'tools.index?file=private', '/login', 'messages.index'] as $page) {
            $this->postJson($url, ['page' => $page] + $data)->assertStatus(422);
        }
        $this->postJson($url, $data + ['url' => '/?q=private'])->assertStatus(422);
        foreach ([['DNT' => '1'], ['Sec-GPC' => '1'], ['X-Prokejem-Test' => '1'], ['User-Agent' => 'Googlebot/2.1']] as $headers) {
            $this->postJson($url, $data, $headers)->assertForbidden();
        }
        $this->withCookie(UsageAnalytics::EXCLUSION_COOKIE, '1')->postJson($url, $data)->assertForbidden();
        $this->withCookie(UsageAnalytics::EXCLUSION_COOKIE, '0')->actingAs(User::factory()->create())
            ->postJson($url, $data)->assertForbidden();
        $this->assertDatabaseCount('guest_presence_leases', 0);
    }

    public function test_disabling_measurement_and_logging_in_clear_the_previously_anonymous_session(): void
    {
        $this->withCookie(config('session.cookie'), Str::random(40));
        $this->postJson(route('guest-presence.store'), $this->signal((string) Str::uuid()))->assertNoContent();
        $this->postJson(route('tool-usage.store'), ['event' => 'disable'])->assertNoContent();
        $this->assertDatabaseCount('guest_presence_leases', 0);
        $this->postJson(route('guest-presence.store'), $this->signal((string) Str::uuid()))->assertNoContent();
        $this->assertDatabaseCount('guest_presence_leases', 1);
        auth()->guard('web')->login(User::factory()->create());
        $this->assertDatabaseCount('guest_presence_leases', 0);
    }
}
