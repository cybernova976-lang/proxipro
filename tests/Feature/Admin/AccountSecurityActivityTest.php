<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Services\UserPresence;
use App\Support\AccountSecurityActivity;
use App\Support\UserLoginHistory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class AccountSecurityActivityTest extends TestCase
{
    use RefreshDatabase;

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
        $presence->heartbeat($member, 'phone', 'one', 2, true);
        $presence->heartbeat($member, 'desktop', 'other', 1, true);
        $this->getJson($url)->assertJsonPath('online', 1)->assertJsonMissingPath('email');
        $presence->heartbeat($member, 'phone', 'one', 3, false);
        $this->getJson($url)->assertJsonPath('online', 1);
        $member->forceFill(['is_active' => false])->save();
        $this->getJson($url)->assertJsonPath('online', 0);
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
        $this->get($url)->assertOk()->assertViewHas('summary', fn ($s) => $s['logins'] === 27 && $s['members'] === 2);
        $this->get($url.'?account='.$member->id.'&action=login&page=2')
            ->assertOk()->assertDontSee($other->email)
            ->assertViewHas('events', fn ($rows) => $rows->total() === 27 && $rows->count() === 2)
            ->assertViewHas('summary', fn ($s) => $s['logins'] === 26 && $s['attempts'] === 1 && $s['requests'] === 1);
        $this->get($url.'?account='.$member->id.'&action=login&method=password')
            ->assertOk()->assertViewHas('events', fn ($rows) => $rows->total() === 1 && $rows->first()->outcome === 'invalid');
    }

    public function test_each_failed_or_throttled_login_is_counted_once_including_an_invalid_form(): void
    {
        $user = User::factory()->create();
        $url = route('login.attempt');
        $this->post($url, ['email' => $user->email])->assertSessionHasErrors('password');
        $this->assertDatabaseHas('account_security_events', ['action' => 'login', 'outcome' => 'incomplete', 'user_id' => $user->id]);
        foreach (range(1, 6) as $i) {
            $this->post($url, ['email' => $user->email, 'password' => 'incorrect'])->assertSessionHasErrors('email');
        }
        $this->assertSame(5, DB::table('account_security_events')->where('outcome', 'invalid')->count());
        $this->assertDatabaseHas('account_security_events', ['action' => 'login', 'outcome' => 'limited', 'user_id' => $user->id]);
        $this->assertDatabaseCount('account_security_events', 7);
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
        foreach ([$token, $form['password'], 'invalid-test-token', 'unknown@example.test'] as $secret) {
            $this->assertStringNotContainsString($secret, $data);
        }
    }
}
