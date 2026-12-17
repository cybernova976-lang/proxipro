<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminNavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_top_bar_separates_back_feed_and_post_logout_on_admin_pages(): void
    {
        $admin = User::factory()->principalAdmin()->create();
        $member = User::factory()->create();
        $this->actingAs($admin);

        foreach ([
            route('admin.dashboard') => route('feed'),
            route('admin.security-activity') => route('admin.dashboard'),
            route('admin.users', ['liste' => 'professionnels']) => route('admin.users'),
            route('admin.users.show', $member) => route('admin.users'),
            route('admin.emails.create') => route('admin.emails.index'),
        ] as $page => $fallback) {
            $this->from('https://outside.example/')->get($page)->assertOk()
                ->assertSeeInOrder([
                    '<nav class="admin-topbar"', 'id="adminBack" href="'.$fallback.'"', 'Retour',
                    'href="'.route('feed').'"', 'id="adminFeedReturn"',
                    'data-session-logout method="POST" action="'.route('logout').'"', 'name="_token"',
                    '<button type="submit"', 'Déconnexion', '</form>', '</nav>',
                ], false)
                ->assertDontSee('href="'.route('logout').'"', false)
                ->assertDontSee('https://outside.example/', false);
        }
    }

    public function test_delegated_admin_returns_to_an_authorized_section_or_the_feed(): void
    {
        $admin = User::factory()->delegatedAdmin('manage_users')->create();
        $this->actingAs($admin)->get(route('admin.verifications'))->assertOk()
            ->assertSee('id="adminBack" href="'.route('admin.users').'"', false);
        $this->get(route('admin.users'))->assertOk()
            ->assertSee('id="adminBack" href="'.route('feed').'"', false);
    }

    public function test_logout_from_a_detail_page_invalidates_the_admin_session(): void
    {
        $admin = User::factory()->principalAdmin()->create();
        $page = route('admin.users.show', User::factory()->create());
        $this->actingAs($admin)->get($page)->assertOk();
        $token = csrf_token();

        $this->from($page)->post(route('logout'), ['_token' => $token])->assertRedirect('/');

        $this->assertGuest();
        $this->assertNotSame($token, csrf_token());
        $this->assertDatabaseHas('account_security_events', [
            'user_id' => $admin->id, 'action' => 'logout', 'outcome' => 'success',
        ]);
        $this->get($page)->assertRedirect(route('login'));
        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
    }
}
