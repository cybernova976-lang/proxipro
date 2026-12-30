<?php

namespace Tests\Feature\Admin;

use App\Http\Middleware\MemberProtection;
use App\Mail\EmailVerificationCode;
use App\Models\Ad;
use App\Models\User;
use App\Services\MemberSecurityReport;
use App\Services\MemberSignals;
use App\Services\UserPresence;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class MemberProtectionTest extends TestCase
{
    use RefreshDatabase;

    private function signup(string $email): array
    {
        return [
            'account_type' => 'particulier', 'firstname' => 'Demo', 'lastname' => 'Exemple',
            'email' => $email, 'country' => 'Mayotte', 'city' => 'Mamoudzou',
            'password' => 'Exemple-sans-usage-2026', 'password_confirmation' => 'Exemple-sans-usage-2026',
            'terms' => '1',
        ];
    }

    public function test_instant_autofill_works_and_reusing_a_form_cannot_send_another_code(): void
    {
        Mail::fake();
        $url = route('register');
        $page = $this->get($url)->assertOk()->assertSee('(facultatif)');
        $this->assertSame(1, preg_match('/name="_form_token" value="([^"]+)"/', $page->getContent(), $match));
        $token = ['_form_token' => $match[1]];
        $this->post($url, $this->signup('first@example.test') + $token)
            ->assertRedirect(route('verification.code.show', ['email' => 'first@example.test']));
        $this->assertDatabaseHas('users', ['email' => 'first@example.test', 'phone' => null, 'email_verified_at' => null]);
        $this->from($url)->post($url, $this->signup('second@example.test') + $token)->assertSessionHasErrors('email');
        $this->assertDatabaseMissing('users', ['email' => 'second@example.test']);
        Mail::assertSent(EmailVerificationCode::class, 1);
        $this->assertDatabaseHas('account_guard_minutes', ['user_id' => null, 'kind' => 'signup_repeat']);
        $this->assertDatabaseMissing('account_guard_minutes', ['kind' => 'signup_pattern']);
    }

    public function test_foreign_or_expired_form_can_be_reloaded_without_a_new_verification_step(): void
    {
        Mail::fake();
        $url = route('register');
        $token = function () use ($url) {
            preg_match('/name="_form_token" value="([^"]+)"/', $this->get($url)->getContent(), $match);

            return ['_form_token' => $match[1]];
        };
        $fields = $this->signup('demo@example.test');
        $fresh = $token();
        $this->withSession(['_token' => 'different-session']);
        $this->from($url)->post($url, $fields + $fresh)->assertSessionHasErrors('email');
        $stale = $token();
        $this->travel(121)->minutes();
        $this->post($url, $fields + $stale)->assertSessionHasErrors('email');
        Mail::assertNothingSent();
        $this->post($url, $fields + $token())->assertSessionHasNoErrors();
        Mail::assertSent(EmailVerificationCode::class, 1);
    }

    public function test_honeypot_and_repeated_valid_signups_are_limited_without_exposing_email(): void
    {
        Mail::fake();
        $url = route('register');
        $this->from($url)->post($url, $this->signup('private@example.test') + ['website_url' => 'filled'])
            ->assertSessionHasErrors('email');
        for ($i = 1; $i <= 3; $i++) {
            $this->post($url, $this->signup("new$i@example.test"))->assertSessionHasNoErrors();
        }
        $this->post($url, $this->signup('new4@example.test'))->assertSessionHasErrors('email');
        $this->assertDatabaseMissing('users', ['email' => 'new4@example.test']);
        $this->assertDatabaseMissing('users', ['email' => 'private@example.test']);
        $this->assertSame(2, (int) MemberSecurityReport::overview()['blocked']);
        $this->assertStringNotContainsString('@', DB::table('account_guard_minutes')->get()->toJson());
        Mail::assertSent(EmailVerificationCode::class, 3);
    }

    public function test_search_hides_private_accounts_and_sensitive_attributes_and_limits_bulk_requests(): void
    {
        $viewer = User::factory()->create();
        $member = User::factory()->create(['profile_public' => true, 'is_active' => true, 'name' => 'Exemple public',
            'phone' => '0123456789', 'address' => 'Adresse fictive', 'email_verification_code' => 'private']);
        User::factory()->create(['name' => 'Exemple privé', 'profile_public' => false]);
        User::factory()->create(['name' => 'Exemple fermé', 'is_active' => false]);
        $this->assertSame([], array_intersect(['email', 'phone', 'address', 'email_verification_code'], array_keys($member->toArray())));
        $this->actingAs($viewer);
        $url = route('users.search', ['q' => 'Exemple']);
        $this->getJson(route('users.search', ['q' => '%%']))->assertExactJson([]);
        $this->getJson($url)->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $member->id)
            ->assertDontSee($member->email)->assertDontSee($member->phone);
        for ($i = 2; $i < MemberProtection::LIMITS['search']; $i++) {
            $this->getJson($url)->assertOk();
        }
        $this->getJson($url)->assertStatus(429);
        $this->assertDatabaseHas('account_guard_minutes', ['user_id' => $viewer->id, 'kind' => 'search_limit']);
        $this->assertDatabaseMissing('account_guard_minutes', ['kind' => 'search']);
        $this->actingAs($member)->getJson($url)->assertOk();
        $this->travel(61)->seconds();
        $this->actingAs($viewer)->getJson($url)->assertOk();
    }

    public function test_public_page_budgets_are_independent_and_head_is_also_limited(): void
    {
        $viewer = User::factory()->create();
        $owner = User::factory()->create(['profile_public' => true, 'is_active' => true]);
        $ad = Ad::create(['title' => 'Exemple', 'description' => 'Travaux', 'category' => 'Plomberie',
            'location' => 'Mamoudzou', 'price' => 100, 'service_type' => 'demande', 'status' => 'active',
            'user_id' => $owner->id]);
        $this->actingAs($viewer);
        foreach (['profile' => route('profile.public', $owner->id), 'ad' => route('ads.show', $ad)] as $kind => $url) {
            for ($i = 0; $i < MemberProtection::LIMITS[$kind]; $i++) {
                $this->get($url)->assertOk();
            }
            $this->head($url)->assertStatus(429)->assertHeader('Retry-After');
            $this->get($url)->assertStatus(429);
            $this->assertDatabaseHas('account_guard_minutes', ['user_id' => $viewer->id, 'kind' => $kind.'_limit', 'hits' => 1]);
        }
    }

    public function test_new_contacts_are_limited_but_existing_contacts_can_still_exchange_messages(): void
    {
        Notification::fake();
        $member = User::factory()->create();
        MemberSignals::observe($member, true, null);
        $this->actingAs($member);
        $send = fn ($recipient) => $this->post(route('messages.create.conversation'), [
            'recipient_id' => $recipient->id, 'message' => 'Une phrase strictement privée',
        ]);
        $contacts = User::factory()->count(MemberProtection::LIMITS['contact'])->create(['is_active' => true]);
        foreach ($contacts as $other) {
            $send($other)->assertRedirect();
        }
        $send(User::factory()->create(['is_active' => true]))->assertStatus(429);
        $send($contacts->first())->assertRedirect();
        $this->assertDatabaseCount('messages', $contacts->count() + 1);
        $this->assertSame($contacts->count(), (int) DB::table('account_guard_minutes')->where('kind', 'contact')->sum('hits'));
        $this->assertStringNotContainsString('strictement', DB::table('account_guard_minutes')->get()->toJson());
    }

    public function test_revising_a_proposal_is_not_a_new_solicitation(): void
    {
        Notification::fake();
        $this->actingAs(User::factory()->create(['user_type' => 'professionnel']));
        $ids = [];
        for ($i = 0; $i <= MemberProtection::LIMITS['proposal']; $i++) {
            $ids[] = Ad::create(['title' => 'Exemple', 'description' => 'Travaux', 'category' => 'Plomberie',
                'location' => 'Mamoudzou', 'price' => 100, 'service_type' => 'demande', 'status' => 'active',
                'user_id' => User::factory()->create()->id])->id;
        }
        $propose = fn ($id) => $this->post(route('proposals.store', $id), [
            'message' => 'Proposition fictive pour cet essai', 'amount' => 50,
        ]);
        $last = array_pop($ids);
        foreach ($ids as $id) {
            $propose($id)->assertRedirect(route('proposals.index'));
        }
        $propose($last)->assertStatus(429);
        $propose($ids[0])->assertRedirect(route('proposals.index'));
        $this->assertDatabaseCount('service_proposals', count($ids));
    }

    public function test_only_the_principal_can_watch_a_member_and_observation_never_changes_access(): void
    {
        $member = User::factory()->create(['is_active' => true]);
        $admin = User::factory()->principalAdmin()->create();
        $viewer = User::factory()->delegatedAdmin('view_security_activity')->create();
        $users = User::factory()->delegatedAdmin('manage_users')->create();
        $url = route('admin.security-activity.observe', $member);
        $details = route('admin.security-activity', ['account' => $member->id]);
        $this->actingAs($viewer)->post($url, ['observe' => 1])->assertForbidden();
        $this->actingAs($users)->post($url, ['observe' => 1])->assertForbidden();
        $this->get($details)->assertForbidden();
        $this->actingAs($admin)->post(route('admin.security-activity.observe', $viewer), ['observe' => 1])->assertForbidden();
        $this->post($url, ['observe' => 1])->assertRedirect($details.'#member-guard');
        $this->post($url, ['observe' => 1])->assertRedirect();
        $this->assertDatabaseCount('account_observations', 1);
        $this->assertTrue($member->fresh()->is_active);
        $this->get(route('admin.users.show', $member))->assertOk()->assertSee('Sous observation');
        $this->actingAs($member)->getJson(route('users.search', ['q' => 'privé']))->assertOk();
        $this->actingAs($viewer)->get($details)->assertOk()->assertSee('Recherches de membres')
            ->assertDontSee('Arrêter l’observation')->assertDontSee('q=priv');
        $this->actingAs($admin)->get($details)->assertOk()->assertSee('Arrêter l’observation');
        $this->post($url, ['observe' => 0])->assertRedirect();
        $this->assertNull(MemberSignals::watch($member->id));
        $this->actingAs($member)->getJson(route('users.search', ['q' => 'autre']))->assertOk();
        $this->assertEquals(1, DB::table('account_guard_minutes')->where('kind', 'search')->sum('hits'));
    }

    public function test_live_signals_are_distinct_from_anonymous_robots_and_manual_watches_and_expire(): void
    {
        $this->freezeTime();
        $admin = User::factory()->principalAdmin()->create();
        [$a, $b, $c] = User::factory()->count(3)->create(['is_active' => true]);
        $presence = app(UserPresence::class);
        foreach ([$a, $b, $c] as $u) {
            $presence->heartbeat($u, 'phone-'.$u->id, 'tab-'.$u->id, 1, true);
        }
        $presence->heartbeat($a, 'pc', 'other', 1, true);
        MemberSignals::observe($a, true, $admin->id);
        MemberSignals::record($b->id, 'agent');
        MemberSignals::record($b->id, 'agent');
        MemberSignals::record($c->id, 'profile_limit');
        MemberSignals::record($c->id, 'contact_limit');
        $this->assertDatabaseHas('account_guard_minutes', ['kind' => 'agent', 'hits' => 2]);
        $url = route('admin.security-activity');
        $this->actingAs($admin)->getJson($url, ['X-Security-Panel' => 'presence'])->assertOk()
            ->assertJsonPath('online', 3)->assertJsonPath('onlineRobots', 0)
            ->assertJsonPath('memberBreakdown', ['ordinary' => 1, 'isolated' => 1, 'multiple' => 1]);
        $this->get($url)->assertOk()->assertSee('Automatisation possible')->assertSee('Sous observation');
        $this->travel(49)->hours();
        MemberSignals::prune();
        $this->assertDatabaseCount('account_guard_minutes', 0);
        $this->assertNotNull(MemberSignals::watch($a->id));
        $this->travel(31)->days();
        MemberSignals::prune();
        $this->assertDatabaseCount('account_observations', 0);
    }
}
