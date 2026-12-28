<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Services\UserPresence;
use App\Support\AccountSecurityActivity;
use App\Support\UserLoginHistory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class AccountSecurityActivityTest extends TestCase
{
    use RefreshDatabase;

    public function test_email_lookup_finds_an_account_even_without_recent_events_and_keeps_email_out_of_links(): void
    {
        $member = User::factory()->create(['email' => 'Camille+test@example.test']);
        $admin = User::factory()->principalAdmin()->create();
        $url = route('admin.security-activity.lookup');
        $journal = route('admin.security-activity', ['account' => $member->id]).'#journal-title';
        $payload = ['lookup_email' => '  CAMILLE+test@Example.test  '];
        $this->actingAs($admin)->get(route('admin.security-activity'))->assertOk()
            ->assertSee('Retrouver un compte par e-mail')->assertSee($url, false);
        $this->postJson($url, $payload)->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('account.name', $member->name)
            ->assertJsonPath('account.email', $member->email)
            ->assertJsonPath('account.profile', route('admin.users.show', $member))
            ->assertJsonPath('account.journal', $journal);
        $this->post($url, $payload)->assertRedirect($journal);
        $this->get($journal)->assertOk()->assertSee($member->email)->assertSee('Voir la fiche utilisateur');
        $this->assertDatabaseCount('account_security_events', 0);
    }

    public function test_email_lookup_requires_security_access_and_respects_user_management_rights(): void
    {
        $member = User::factory()->create();
        $url = route('admin.security-activity.lookup');
        $payload = ['lookup_email' => $member->email];
        $this->postJson($url, $payload)->assertUnauthorized();
        foreach ([User::factory(), User::factory()->delegatedAdmin('view_stats'), User::factory()->delegatedAdmin('manage_users')] as $factory) {
            $this->actingAs($factory->create())->postJson($url, $payload)->assertForbidden()->assertDontSee($member->email);
        }
        $this->actingAs(User::factory()->delegatedAdmin('view_security_activity')->create())
            ->postJson($url, $payload)->assertOk()
            ->assertJsonPath('account.name', $member->name)
            ->assertJsonPath('account.profile', null)
            ->assertJsonPath('account.journal', route('admin.security-activity', ['account' => $member->id]).'#journal-title');
        $this->get(route('admin.users.show', $member))->assertForbidden();
    }

    public function test_email_lookup_uses_exact_current_addresses_and_does_not_change_refusals(): void
    {
        $url = route('admin.security-activity.lookup');
        $old = User::factory()->create(['email' => 'ancienne@example.test']);
        AccountSecurityActivity::record('login', 'password', 'invalid', email: $old->email);
        $old->update(['email' => 'nouvelle@example.test']);
        $this->actingAs(User::factory()->principalAdmin()->create())
            ->get(route('admin.security-activity'))->assertOk()->assertSee('value="ancienne@example.test"', false)
            ->assertSee('form="security-quick-lookup"', false);
        $payload = ['lookup_email' => 'ancienne@example.test'];
        $this->postJson($url, $payload)->assertOk()->assertJsonPath('account', null)
            ->assertJsonPath('message', 'Aucun compte actuel ne correspond à cette adresse e-mail.');
        $new = User::factory()->create(['email' => $payload['lookup_email']]);
        $this->postJson($url, $payload)->assertOk()->assertJsonPath('account.name', $new->name);
        $this->assertSame($old->id, DB::table('account_security_events')->sole()->user_id);
        $this->postJson($url, ['lookup_email' => 'anc%enne@example.test'])->assertOk()->assertJsonPath('account', null);
        $new->delete();
        $this->postJson($url, $payload)->assertOk()->assertJsonPath('account', null);
        foreach (['', 'ancienne', ['invalid'], str_repeat('a', 250).'@test.fr'] as $invalid) {
            $this->postJson($url, ['lookup_email' => $invalid])->assertUnprocessable()->assertJsonValidationErrors('lookup_email');
        }
    }

    public function test_email_lookup_does_not_choose_between_addresses_differing_only_in_case(): void
    {
        User::factory()->create(['email' => 'Camille@example.test']);
        User::factory()->create(['email' => 'camille@example.test']);

        $this->actingAs(User::factory()->principalAdmin()->create())
            ->postJson(route('admin.security-activity.lookup'), ['lookup_email' => 'CAMILLE@example.test'])
            ->assertOk()->assertJsonPath('account', null)
            ->assertJsonPath('message', fn ($message) => str_contains($message, 'Plusieurs comptes'));
    }

    public function test_nominative_activity_requires_its_own_privilege_for_html_and_presence(): void
    {
        $url = route('admin.security-activity');
        $this->get($url)->assertRedirect(route('login'));
        foreach ([User::factory(), User::factory()->delegatedAdmin('view_stats'), User::factory()->delegatedAdmin('manage_users')] as $factory) {
            $this->actingAs($factory->create())->get($url)->assertForbidden();
            $this->getJson($url)->assertForbidden();
        }
        $analyst = User::factory()->delegatedAdmin('view_security_activity')->create();
        $this->actingAs($analyst)->get(route('admin.dashboard'))->assertRedirect($url);
        $this->get($url)->assertOk()->assertSee('Activité et sécurité');
        $this->get(route('admin.users'))->assertForbidden();
        $this->actingAs(User::factory()->principalAdmin()->create())->get($url)->assertOk();
    }

    public function test_presence_is_deduplicated_and_expired_hidden_or_inactive_tabs_are_not_counted(): void
    {
        $admin = User::factory()->principalAdmin()->create();
        $member = User::factory()->create(['is_active' => true]);
        $presence = app(UserPresence::class);
        $presence->heartbeat($member, 'phone', 'one', 1, true);
        $this->travel(76)->seconds();
        $url = route('admin.security-activity');
        $this->actingAs($admin)->getJson($url)->assertJsonPath('online', 0);
        $this->get($url)->assertSee('data-online-count>0</b>', false)->assertSee('Aucun membre en ligne en ce moment.');
        $presence->heartbeat($member, 'phone', 'one', 2, true);
        $presence->heartbeat($member, 'desktop', 'other', 1, true);
        $html = $this->getJson($url)->assertJsonPath('online', 1)->json('profilesHtml');
        $this->assertSame(1, substr_count($html, e($member->email)));
        $this->assertStringContainsString(route('admin.users.show', $member), $html);
        $this->get($url)->assertSee('data-online-count>1</b>', false)->assertSee($member->email)->assertSee($member->name);
        $reader = User::factory()->delegatedAdmin('view_security_activity')->create();
        $limitedHtml = $this->actingAs($reader)->getJson($url)->json('profilesHtml');
        $this->assertStringNotContainsString(route('admin.users.show', $member), $limitedHtml);
        $this->assertStringContainsString('account='.$member->id, $limitedHtml);
        $presence->heartbeat($member, 'phone', 'one', 3, false);
        $this->getJson($url)->assertJsonPath('online', 1);
        $member->forceFill(['is_active' => false])->save();
        $empty = $this->getJson($url)->assertJsonPath('online', 0)->json('profilesHtml');
        $this->assertStringNotContainsString(e($member->email), $empty);
    }

    public function test_window_counts_more_than_three_logins_and_scopes_account_filters_and_pagination(): void
    {
        $member = User::factory()->create();
        $other = User::factory()->create();
        $this->freezeTime();
        UserLoginHistory::record($member, 'password');
        $this->travel(49)->hours();
        foreach (range(1, 26) as $index) {
            UserLoginHistory::record($member, 'google');
        }
        UserLoginHistory::record($other, 'password');
        AccountSecurityActivity::record('login', 'password', 'invalid', $member->id);
        AccountSecurityActivity::record('reset_request', 'email', 'sent', $member->id);
        $this->actingAs(User::factory()->principalAdmin()->create());
        $url = route('admin.security-activity');
        $this->get($url)->assertOk()->assertViewHas('summary', fn ($s) => $s['logins'] === 27 && $s['members'] === 2)
            ->assertSee('26 connexions')->assertViewHas('loginHistory', fn ($history) => $history[$member->id]->count() === 26);
        $this->get($url.'?account='.$member->id.'&action=login')
            ->assertOk()->assertDontSee($other->email)
            ->assertViewHas('eventCount', 27)
            ->assertViewHas('events', fn ($rows) => $rows->total() === 1 && $rows->first()->count() === 27)
            ->assertSee('25 connexions précédentes')->assertSee('26 événements précédents')
            ->assertViewHas('summary', fn ($s) => $s['logins'] === 26 && $s['attempts'] === 1)
            ->assertViewHas('recoveries', fn ($rows) => $rows->first()->requests === 1);
        $this->get($url.'?account='.$member->id.'&action=login&method=password')
            ->assertOk()->assertViewHas('events', fn ($rows) => $rows->total() === 1 && $rows->first()->sole()->outcome === 'invalid');
    }

    public function test_principal_sign_ins_stay_auditable_but_never_inflate_the_general_statistics(): void
    {
        $this->freezeTime();
        $owner = User::factory()->principalAdmin()->create(['is_active' => true, 'admin_profile_visible' => true]);
        $reader = User::factory()->delegatedAdmin('view_security_activity')->create();
        $member = User::factory()->create(['is_active' => true]);
        $url = route('admin.security-activity');
        $personal = route('admin.security-activity', ['account' => $owner->id]);
        foreach (range(1, 18) as $n) {
            AccountSecurityActivity::record('login', $n % 2 ? 'passkey' : 'password', 'success', $owner->id);
        }
        $this->actingAs($owner)->get($url)->assertOk()
            ->assertViewHas('summary', fn ($s) => $s['logins'] === 0 && $s['members'] === 0)
            ->assertViewHas('loginProfiles', fn ($rows) => $rows->total() === 0)
            ->assertViewHas('eventCount', 18)->assertSee($personal.'#logins-title', false);
        $this->get($personal)->assertOk()->assertSee('18 connexions')->assertSee('17 connexions précédentes');

        foreach ([$owner, $member] as $user) {
            app(UserPresence::class)->heartbeat($user, 'desktop-'.$user->id, 'tab', 1, true);
        }
        AccountSecurityActivity::record('login', 'google', 'success', $member->id);
        AccountSecurityActivity::record('login', 'password', 'success', $reader->id);
        foreach (range(1, 5) as $n) {
            AccountSecurityActivity::record('login', 'password', 'invalid', $owner->id);
        }
        foreach ([$owner, $reader] as $viewer) {
            $this->actingAs($viewer)->get($url)->assertOk()
                ->assertViewHas('summary', fn ($s) => $s['logins'] === 2 && $s['members'] === 2 && $s['attempts'] === 5)
                ->assertViewHas('loginHistory', fn ($rows) => ! $rows->has($owner->id))
                ->assertViewHas('onlineProfiles', fn ($rows) => $rows->total() === 1 && $rows->first()->id === $member->id)
                ->assertViewHas('alerts', fn ($alerts) => $alerts['account']['account'] === $owner->id)
                ->assertViewHas('eventCount', 25);
            $this->getJson($url)->assertOk()->assertJsonPath('online', 1)->assertJsonPath('alertCount', 1);
            $this->get($url.'?action=login&outcome=success')->assertOk()->assertViewHas('eventCount', 2)
                ->assertViewHas('events', fn ($rows) => ! $rows->getCollection()->flatten()->pluck('user_id')->contains($owner->id));
        }
        $this->assertDatabaseCount('account_security_events', 25);
    }

    public function test_journal_paginates_people_and_keeps_unidentified_attempts_separate_from_accounts(): void
    {
        $this->freezeTime();
        $address = 'avant@example.test';
        AccountSecurityActivity::record('login', 'password', 'invalid', email: $address);
        AccountSecurityActivity::record('login', 'password', 'limited', email: strtoupper($address));
        $member = User::factory()->create(['email' => $address]);
        AccountSecurityActivity::record('login', 'google', 'success', $member->id);
        foreach (User::factory()->count(24)->create() as $other) {
            AccountSecurityActivity::record('login', 'password', 'success', $other->id);
        }
        AccountSecurityActivity::record('logout', 'session', 'success', $member->id);
        $url = route('admin.security-activity');
        $this->actingAs(User::factory()->principalAdmin()->create())
            ->get($url)->assertOk()->assertSee('1 événement précédent')
            ->assertViewHas('eventCount', 28)
            ->assertViewHas('events', fn ($groups) => $groups->total() === 26 && $groups->count() === 25
                && $groups->first()->pluck('action')->all() === ['logout', 'login']);
        $this->get($url.'?page=2')->assertOk()
            ->assertViewHas('events', fn ($groups) => $groups->count() === 1
                && $groups->first()->pluck('outcome')->all() === ['limited', 'invalid']
                && $groups->first()->pluck('user_id')->all() === [null, null]);
    }

    public function test_login_cards_show_every_success_with_its_own_local_time_and_method_in_recent_first_order(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-08 21:30:15', 'UTC'));
        $member = User::factory()->create(['name' => 'Camille Martin']);
        $other = User::factory()->create(['name' => 'Alex Dupont']);
        $reader = User::factory()->delegatedAdmin('view_security_activity')->create();
        $record = function (User $user, string $time, string $method, string $outcome = 'success') {
            DB::table('account_security_events')->insert([
                'user_id' => $user->id, 'action' => 'login', 'method' => $method, 'outcome' => $outcome, 'occurred_at' => $time,
            ]);
        };
        $record($member, '2026-12-06 21:30:14', 'password'); // One second outside the window.
        $record($member, '2026-12-06 21:30:15', 'password');
        $record($other, '2026-12-08 14:02:52', 'google');
        $record($member, '2026-12-08 20:59:58', 'reset_sms');
        $record($member, '2026-12-08 21:30:15', 'google');
        $record($member, '2026-12-08 21:30:15', 'reset_email');
        $record($member, '2026-12-08 21:30:15', 'password', 'invalid');
        $record($other, '2026-12-08 21:30:16', 'password'); // Future timestamp.
        $response = $this->actingAs($reader)->get(route('admin.security-activity'))->assertOk();
        $this->view('admin.security.login-profiles', $response->original->getData())->assertSeeInOrder([
            $member->email, '4 connexions', '09/12/2026', '00:30:15', 'Après réinitialisation par e-mail',
            '09/12/2026', '00:30:15', 'Google', '08/12/2026', '23:59:58', 'Après réinitialisation par SMS',
            '07/12/2026', '00:30:15', 'E-mail et mot de passe',
            $other->email, '1 connexion', '08/12/2026', '17:02:52', 'Google',
        ])->assertDontSee(route('admin.users.show', $member->id), false);
        $this->get(route('admin.security-activity', ['account' => $other->id]))->assertOk()
            ->assertViewHas('loginProfiles', fn ($rows) => $rows->total() === 1 && $rows->first()->id === $other->id)
            ->assertDontSee($member->email);
    }

    public function test_recovery_profiles_show_attempts_by_stage_and_account_across_journal_pages(): void
    {
        $this->freezeTime();
        $member = User::factory()->create(['name' => 'Camille <Martin>']);
        $other = User::factory()->create();
        AccountSecurityActivity::record('reset_request', 'sms', 'sent', $member->id);
        $this->travel(49)->hours();
        $url = route('admin.security-activity');
        $this->actingAs(User::factory()->principalAdmin()->create())->get($url)->assertOk()
            ->assertSee('Aucune tentative de réinitialisation enregistrée')->assertDontSee($member->email);
        AccountSecurityActivity::record('reset_request', 'email', 'sent', $member->id);
        AccountSecurityActivity::record('reset_request', 'sms', 'wait', $member->id);
        AccountSecurityActivity::record('sms_check', 'sms', 'invalid', $member->id);
        AccountSecurityActivity::record('sms_check', 'sms', 'success', $member->id);
        AccountSecurityActivity::record('reset', 'sms', 'success', $member->id);
        AccountSecurityActivity::record('reset_request', 'email', 'unknown');
        AccountSecurityActivity::record('reset_request', 'email', 'sent', $other->id);
        foreach (range(1, 26) as $ignored) {
            AccountSecurityActivity::record('login', 'password', 'success', $other->id);
        }
        $response = $this->get($url)->assertOk()
            ->assertSee($member->name)->assertSee($member->email)->assertSee('2 tentatives')->assertSee('2 essais')
            ->assertSee('1 par e-mail · 1 par SMS')->assertSee('1 changement effectué')
            ->assertSee('Tentatives sans compte identifié')->assertSee('Voir le détail des tentatives');
        $profiles = $response->viewData('recoveries');
        $this->assertSame(3, $profiles->total());
        $row = $profiles->firstWhere('id', $member->id);
        $this->assertEquals([2, 1, 1, 2, 1, 1, 1], [
            $row->requests, $row->email_requests, $row->sms_requests, $row->code_checks,
            $row->valid_codes, $row->submissions, $row->completions,
        ]);
        $this->get($url.'?account='.$member->id.'&action=recovery')
            ->assertOk()->assertDontSee($other->email)->assertDontSee('Tentatives sans compte identifié')
            ->assertViewHas('eventCount', 5)
            ->assertViewHas('events', fn ($events) => $events->first()->count() === 5);
    }

    public function test_login_presence_and_recovery_profiles_can_be_paged_independently(): void
    {
        $this->freezeTime();
        $admin = User::factory()->principalAdmin()->create();
        $presence = app(UserPresence::class);
        foreach (range(1, 13) as $index) {
            $member = User::factory()->create(['name' => sprintf('Membre %02d', $index), 'is_active' => true]);
            $presence->heartbeat($member, 'session'.$index, 'tab', 1, true);
            AccountSecurityActivity::record('reset_request', 'email', 'sent', $member->id);
            AccountSecurityActivity::record('login', 'password', 'success', $member->id);
        }
        $url = route('admin.security-activity').'?presence_page=2&recovery_page=2&login_page=1&action=change';
        $this->actingAs($admin)->get($url)->assertOk()
            ->assertViewHas('onlineProfiles', fn ($list) => $list->count() === 1 && $list->first()->id === $member->id)
            ->assertViewHas('recoveries', fn ($list) => $list->count() === 5 && $list->total() === 13)
            ->assertViewHas('loginProfiles', fn ($list) => $list->count() === 8 && $list->total() === 13)
            ->assertViewHas('events', fn ($list) => $list->isEmpty());
        $secondPage = $this->get(route('admin.security-activity', ['login_page' => 2]))->assertOk();
        $this->assertCount(5, $secondPage->viewData('loginHistory'));
        $this->assertTrue($secondPage->viewData('loginHistory')->has($member->id));
        $fragment = $this->getJson($url)->assertJsonPath('online', 13)->json('profilesHtml');
        $this->assertStringContainsString('Membre 13', $fragment);
        $this->assertStringNotContainsString('Membre 01', $fragment);
        $this->assertStringContainsString('recovery_page=2', $fragment);
    }

    public function test_each_failed_or_throttled_login_is_counted_once_including_an_invalid_form(): void
    {
        $user = User::factory()->create();
        $url = route('login.attempt');
        $this->post($url, ['email' => $user->email])->assertSessionHasErrors('password');
        $this->assertDatabaseHas('account_security_events', [
            'action' => 'login', 'outcome' => 'incomplete', 'user_id' => $user->id, 'attempted_email' => null,
        ]);
        foreach (range(1, 6) as $i) {
            $this->post($url, ['email' => $user->email, 'password' => 'incorrect'])->assertSessionHasErrors('email');
        }
        $this->assertSame(5, DB::table('account_security_events')->where('outcome', 'invalid')->count());
        $this->assertDatabaseHas('account_security_events', ['action' => 'login', 'outcome' => 'limited', 'user_id' => $user->id]);
        $this->assertDatabaseCount('account_security_events', 7);
        $submitted = $user->email;
        $user->update(['email' => 'changed@example.test']);
        $events = DB::table('account_security_events')->whereIn('outcome', ['limited', 'invalid'])->get();
        foreach ($events as $event) {
            $this->assertSame($submitted, Crypt::decryptString($event->attempted_email));
        }
        $this->actingAs(User::factory()->principalAdmin()->create())
            ->get(route('admin.security-activity', ['account' => $user->id]))
            ->assertOk()->assertSee('E-mail utilisé')->assertSee($submitted)->assertSee('Limite atteinte');
    }

    public function test_refused_login_displays_the_submitted_address_only_in_the_authorized_journal(): void
    {
        $address = 'Visiteur+test@example.test';
        $password = 'secret-ne-pas-enregistrer';
        $this->post(route('login.attempt'), ['email' => $address, 'password' => $password])
            ->assertSessionHasErrors('email');
        $event = DB::table('account_security_events')->sole();
        $this->assertNull($event->user_id);
        $this->assertSame('invalid', $event->outcome);
        $this->assertSame($address, Crypt::decryptString($event->attempted_email));
        $this->assertStringNotContainsString($address, json_encode($event));
        $this->assertStringNotContainsString($password, json_encode($event));

        $url = route('admin.security-activity', ['action' => 'login', 'method' => 'password']);
        $this->actingAs(User::factory()->delegatedAdmin('view_stats')->create())
            ->get($url)->assertForbidden()->assertDontSee($address);
        $this->actingAs(User::factory()->delegatedAdmin('view_security_activity')->create())
            ->get($url)->assertOk()->assertSeeInOrder([$address, 'Compte non identifié', 'Refusé'])
            ->assertDontSee($password)->assertDontSee($event->attempted_email);
        $this->getJson($url)->assertOk()->assertDontSee($address);
        DB::table('account_security_events')->where('id', $event->id)
            ->update(['occurred_at' => now('UTC')->subHours(49)]);
        $this->get($url)->assertOk()->assertDontSee($address);
    }

    public function test_refusals_without_a_recoverable_address_keep_the_journal_readable(): void
    {
        AccountSecurityActivity::record('login', 'password', 'invalid');
        AccountSecurityActivity::record('login', 'password', 'invalid', email: 'not-an-email');
        $this->assertSame(2, DB::table('account_security_events')->whereNull('attempted_email')->count());
        DB::table('account_security_events')->where('id', DB::table('account_security_events')->max('id'))
            ->update(['attempted_email' => 'broken-ciphertext']);
        $this->actingAs(User::factory()->principalAdmin()->create())
            ->get(route('admin.security-activity'))->assertOk()->assertSee('E-mail indisponible')
            ->assertDontSee('not-an-email')->assertDontSee('broken-ciphertext');
    }

    public function test_reset_requests_failures_and_completions_are_distinct_and_secrets_are_never_stored(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $this->post(route('password.email'), ['email' => 'unknown@example.test']);
        $this->post(route('password.email'), ['email' => $user->email]);
        $form = ['email' => $user->email, 'password' => 'Nouveau-mot-secret-18', 'password_confirmation' => 'Nouveau-mot-secret-18'];
        $this->post(route('password.update'), ['token' => 'invalid-test-token'] + $form)->assertSessionHasErrors('email');
        $token = Password::broker()->createToken($user);
        $this->post(route('password.update'), ['token' => $token] + $form)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('account_security_events', ['action' => 'reset_request', 'method' => 'email', 'user_id' => null, 'outcome' => 'unknown']);
        $this->assertDatabaseHas('account_security_events', ['action' => 'reset_request', 'method' => 'email', 'user_id' => $user->id, 'outcome' => 'sent']);
        $this->assertDatabaseHas('account_security_events', ['action' => 'reset', 'outcome' => 'invalid', 'user_id' => $user->id]);
        $this->assertDatabaseHas('account_security_events', ['action' => 'reset', 'method' => 'email', 'outcome' => 'success', 'user_id' => $user->id]);
        $this->assertDatabaseHas('account_security_events', ['action' => 'login', 'method' => 'reset_email', 'outcome' => 'success', 'user_id' => $user->id]);
        $data = DB::table('account_security_events')->get()->toJson();
        $this->assertSame(0, DB::table('account_security_events')->whereNotNull('attempted_email')->count());
        foreach ([$token, $form['password'], 'invalid-test-token', 'unknown@example.test'] as $secret) {
            $this->assertStringNotContainsString($secret, $data);
        }
    }
}
