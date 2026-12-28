<?php

namespace Tests\Feature\Admin;

use App\Models\Conversation;
use App\Models\User;
use App\Services\UserPresence;
use App\Support\MemberPage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class MemberPagePresenceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->freezeTime();
        config(['admin.guard_traffic' => false]);
    }

    private function member(): User
    {
        return User::factory()->create(['is_active' => true]);
    }

    public function test_tools_only_offer_link_sharing_and_support_stays_in_member_privacy_settings(): void
    {
        $url = route('tools.index');
        $this->get($url)->assertOk()->assertDontSee('data-assist-start', false);
        $this->actingAs(User::factory()->delegatedAdmin('view_security_activity')->create(['is_active' => true]))
            ->get($url)->assertOk()->assertDontSee('data-assist-start', false);
        $this->actingAs($this->member())->get($url)->assertOk()
            ->assertSee('Partager le lien')->assertDontSee('Activer le partage')
            ->assertDontSee('partage-rubrique')->assertDontSee('data-assist-panel', false)
            ->assertDontSee('data-assist-id=', false)->assertSee('aria-controls="tool-share"', false);
        $this->get(route('tools.pdf-form'))->assertOk()->assertDontSee('partage-rubrique');
        $this->get(route('legal.cookies'))->assertOk()->assertSee('Partager pendant 10 minutes');
    }

    public function test_only_the_member_can_explicitly_share_their_section_temporarily_without_enabling_analytics(): void
    {
        $this->withHeader('DNT', '1')->withCredentials()->withCookie(config('session.cookie'), Str::random(40));
        $endpoint = route('presence.assistance');
        $this->postJson($endpoint, ['action' => 'start'])->assertUnauthorized();
        $this->actingAs(User::factory()->delegatedAdmin('view_security_activity')->create(['is_active' => true]))
            ->postJson($endpoint, ['action' => 'start'])->assertForbidden();
        $this->actingAs($member = $this->member());
        $this->get(route('tools.index'))->assertOk()->assertDontSee('Partager pendant 10 minutes')
            ->assertDontSee('data-assist-section=', false)->assertDontSee('js/tool-usage.js');
        $signal = ['tab_id' => (string) Str::uuid(), 'active' => true, 'page_state' => 'browser'];
        $pulse = fn ($seq, $key, $section = 'tools.index') => $this->postJson(route('presence.heartbeat'), $signal
            + ['sequence' => $seq, 'assistance' => $key, 'shared_section' => $section]);
        $profile = fn () => UserPresence::onlineMembers(null)->sole();
        $pulse(1, (string) Str::uuid())->assertOk()->assertJsonPath('sharing', false);
        $this->assertNull($profile()->page_key);
        $id = $this->postJson($endpoint, ['action' => 'start'])->assertOk()->json('id');
        $this->get(route('tools.index'))->assertOk()->assertSee('data-assist-section="tools.index"', false)
            ->assertSee('data-member-page=""', false)->assertDontSee('js/tool-usage.js')->assertSee('Arrêter');
        $pulse(2, $id)->assertOk()->assertJsonPath('sharing', true);
        $this->assertSame('tools.index', $profile()->page_key);
        $this->assertSame('shared', $profile()->page_state);
        $pulse(3, $id, 'tools.pdf-form')->assertOk();
        $this->assertSame('tools.pdf-form', $profile()->page_key);
        $pulse(4, $id, 'messages.42')->assertUnprocessable();
        $pulse(5, (string) Str::uuid())->assertOk()->assertJsonPath('sharing', false);
        $this->assertNull($profile()->page_key);
        $pulse(6, $id)->assertOk();
        $this->postJson($endpoint, ['action' => 'stop'])->assertOk();
        $this->assertNull($profile()->page_key);
        $pulse(7, $id)->assertOk()->assertJsonPath('sharing', false);
        $id = $this->postJson($endpoint, ['action' => 'start'])->assertOk()->json('id');
        $this->travel(599)->seconds();
        $pulse(8, $id)->assertOk()->assertJsonPath('sharing', true);
        $this->travel(1)->seconds();
        $this->assertSame(0, UserPresence::onlineMembers(null)->count());
        $pulse(9, $id)->assertOk()->assertJsonPath('sharing', false);
        $this->assertNull($profile()->page_key);
        $this->assertDatabaseCount('usage_daily_metrics', 0);
    }

    public function test_visible_section_moves_between_tabs_and_devices_without_resetting_duration(): void
    {
        $service = app(UserPresence::class);
        $member = $this->member();
        $reader = User::factory()->delegatedAdmin('view_security_activity')->create();
        $this->actingAs($reader);
        $url = route('admin.security-activity');
        $summary = fn () => $this->getJson($url, ['X-Security-Panel' => 'presence'])
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertJsonPath('online', 1)
            ->assertJsonPath('guestSessions', 0)->json('profilesHtml');
        $service->heartbeat($member, 'phone', 'first', 1, true, 'feed');
        $this->get($url)->assertOk()->assertSee('Fil d’actualité')->assertSee('moins d’une minute');
        $this->travel(55)->seconds();
        $service->heartbeat($member, 'desktop', 'other', 1, true, 'tools.index');
        $this->travel(7)->seconds();
        $service->heartbeat($member, 'phone', 'first', 2, true, 'feed');
        $html = $summary();
        $this->assertSame(1, substr_count($html, e($member->email)));
        $this->assertStringContainsString('Prokejem Outils', $html);
        $this->assertStringContainsString('1 min', $html);
        $this->assertStringNotContainsString('Fil d’actualité', $html);
        $service->heartbeat($member, 'phone', 'first', 3, true, 'feed', true);
        $this->assertStringContainsString('Fil d’actualité', $summary());
        $service->heartbeat($member, 'phone', 'first', 5, false);
        $service->heartbeat($member, 'phone', 'first', 4, true, 'feed', true);
        $this->assertStringContainsString('Prokejem Outils', $summary());
        $this->assertDatabaseMissing('user_presence_leases', ['page_key' => 'feed']);
        $service->heartbeat($member, 'desktop', 'other', 2, false);
        $this->travel(2)->seconds();
        $service->heartbeat($member, 'desktop', 'next', 1, true, 'pro.invoices.create');
        $html = $summary();
        $this->assertStringContainsString('Création de facture', $html);
        $this->assertStringContainsString('1 min', $html);
        $this->travel(75)->seconds();
        $this->getJson($url, ['X-Security-Panel' => 'presence'])->assertJsonPath('online', 0);
        $service->heartbeat($member, 'desktop', 'next', 2, true, 'feed');
        $this->assertStringContainsString('moins d’une minute', $summary());
    }

    public function test_only_generic_page_names_reach_authorised_administrators(): void
    {
        $member = $this->member();
        $other = $this->member();
        $conversation = Conversation::getOrCreate($member->id, $other->id, 'Sujet confidentiel');
        $url = route('presence.heartbeat');
        $this->actingAs($member);
        foreach (['feed', 'tools.index', 'tools.pdf-form', 'tools.pdf-editor', 'employment.index', 'ads.index'] as $name) {
            $this->get(route($name).'?q=private')->assertOk()->assertSee('data-member-page="'.$name.'"', false)
                ->assertDontSee('data-guest-presence=', false);
        }
        $this->get(route('messages.show', $conversation))->assertOk()->assertSee('data-member-page="messages.index"', false);
        $signal = ['tab_id' => (string) Str::uuid(), 'active' => true, 'sequence' => 1, 'focused' => true];
        foreach (['https://example.test/', 'tools.index?file=private', 'messages.42', 'admin.users'] as $page) {
            $this->postJson($url, $signal + ['page' => $page])->assertUnprocessable();
        }
        $this->postJson($url, $signal + ['page' => 'messages.index'])->assertOk();
        $this->assertDatabaseHas('user_presence_leases', ['page_key' => 'messages.index', 'user_id' => $member->id]);
        $this->actingAs($other)->postJson($url, ['tab_id' => (string) Str::uuid(), 'conversation_ids' => [$conversation->id]] + $signal)
            ->assertOk()->assertDontSee('messages.index')->assertDontSee('Messagerie')->assertDontSee('online_since');
        $summary = route('admin.security-activity');
        $headers = ['X-Security-Panel' => 'presence'];
        $this->actingAs(User::factory()->delegatedAdmin('view_stats')->create())->getJson($summary, $headers)->assertForbidden();
        $this->actingAs(User::factory()->delegatedAdmin('view_security_activity')->create());
        $html = $this->getJson($summary, $headers)->assertOk()->json('profilesHtml');
        $this->assertStringContainsString('Messagerie', $html);
        $this->assertStringNotContainsString('Sujet confidentiel', $html);
        $this->assertStringNotContainsString($signal['tab_id'], $html);
        $this->assertStringNotContainsString('messages.index', $html);
    }

    public function test_admin_can_distinguish_old_tabs_unmapped_pages_and_privacy_without_recording_the_page(): void
    {
        $member = $this->member();
        $admin = User::factory()->delegatedAdmin('view_security_activity')->create();
        $this->withCredentials()->withCookie(config('session.cookie'), Str::random(40));
        $tab = (string) Str::uuid();
        $signal = ['tab_id' => $tab, 'active' => true];
        foreach ([
            [[], [], 'Page à recharger sur l’appareil'],
            [['page_state' => 'unknown'], [], 'Page non répertoriée'],
            [['page' => 'feed', 'page_state' => 'hidden'], [], 'Rubrique masquée'],
            [['page' => 'tools.index'], ['Sec-GPC' => '1'], 'Rubrique masquée par le navigateur'],
            [['page' => 'tools.index'], [], 'Prokejem Outils'],
        ] as $index => [$payload, $headers, $label]) {
            $this->actingAs($member)->postJson(route('presence.heartbeat'), $signal + $payload + ['sequence' => $index + 1], $headers)
                ->assertOk()->assertDontSee('page_state');
            $html = $this->actingAs($admin)->getJson(route('admin.security-activity'), ['X-Security-Panel' => 'presence'])
                ->assertOk()->assertJsonPath('online', 1)->json('profilesHtml');
            $this->assertStringContainsString($label, $html);
            $this->assertSame($index === 4 ? 'tools.index' : null, UserPresence::onlineMembers(null)->sole()->page_key);
        }
        $this->actingAs($member)->postJson(route('presence.heartbeat'), ['tab_id' => $tab, 'active' => false, 'sequence' => 6])->assertOk();
        $this->assertDatabaseHas('user_presence_leases', ['tab_id' => $tab, 'page_state' => null, 'page_key' => null]);
    }

    public function test_opt_out_clears_the_section_and_preserves_a_members_online_status(): void
    {
        $this->actingAs($member = $this->member())->withCredentials()->withCookie(config('session.cookie'), Str::random(40));
        $signal = ['tab_id' => (string) Str::uuid(), 'active' => true, 'page' => 'feed'];
        $this->postJson(route('presence.heartbeat'), $signal + ['sequence' => 1])->assertOk();
        $this->assertDatabaseHas('user_presence_leases', ['page_key' => 'feed']);
        $this->postJson(route('tool-usage.store'), ['event' => 'disable'])->assertNoContent();
        $this->assertNull(UserPresence::onlineMembers(null)->sole()->page_key);
        foreach ([['DNT' => '1'], ['Sec-GPC' => '1']] as $i => $headers) {
            $this->postJson(route('presence.heartbeat'), $signal + ['sequence' => $i + 2], $headers)->assertOk();
            $this->assertNull(UserPresence::onlineMembers(null)->sole()->page_key);
        }
        $this->get(route('tools.index'))->assertOk();
        $this->assertSame('private', MemberPage::forPage(request(), true));
        $this->assertSame($member->id, UserPresence::onlineMembers(null)->sole()->id);
        $this->post(route('logout'));
        $this->assertSame(0, UserPresence::onlineMembers(null)->count());
    }
}
