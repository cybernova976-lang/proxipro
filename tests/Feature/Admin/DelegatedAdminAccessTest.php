<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Support\AdminAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class DelegatedAdminAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_promoting_a_member_for_statistics_only_opens_aggregate_reports(): void
    {
        Notification::fake();
        $principal = User::factory()->principalAdmin()->create();
        $analyst = User::factory()->create();
        $member = User::factory()->create(['profile_public' => false]);
        $this->actingAs($principal)->post(route('admin.admins.promote', $analyst), [
            'privileges' => ['view_stats'],
        ])->assertSessionHas('success');

        $analyst->refresh();
        $this->actingAs($analyst)->get(route('admin.dashboard'))->assertRedirect(route('admin.stats'));
        foreach (['admin.stats', 'admin.usage', 'admin.tools', 'admin.campaigns'] as $name) {
            $this->get(route($name))->assertOk()->assertDontSee($member->email)
                ->assertDontSee(route('admin.users'), false)->assertDontSee(route('admin.settings'), false);
        }
        $this->get(route('admin.stats'))->assertDontSee('Top 10 Utilisateurs')->assertDontSee('Recensement des utilisateurs');
        $this->get(route('profile.public', $member))->assertNotFound();

        foreach (['admin.users', 'admin.export', 'admin.admins', 'admin.payments.index', 'admin.emails.index', 'admin.deleted-accounts'] as $name) {
            $this->get(route($name))->assertForbidden();
        }
        $this->put(route('admin.users.update', $member), ['name' => 'Modification refusée'])->assertForbidden();
        $this->delete(route('admin.users.delete', $member))->assertForbidden();
        $this->post(route('admin.accounts.restore', $member))->assertForbidden();
        $this->post(route('admin.settings.general'), ['contact_email' => $member->email])->assertForbidden();
        $this->post(route('admin.subscriptions.provider.grant'), ['email' => $member->email])->assertForbidden();
        $this->put(route('admin.admins.privileges', $analyst), ['privileges' => ['manage_users']])->assertForbidden();
        $this->assertSame(['view_stats'], $analyst->fresh()->adminPrivilegeList());
        $this->assertSame($member->name, $member->fresh()->name);
        $this->assertDatabaseCount('pro_subscriptions', 0);

        // Keep this role read-only as new administration routes are introduced.
        foreach (Route::getRoutes() as $route) {
            if (in_array('admin', $route->gatherMiddleware(), true) && AdminAccess::allows($analyst, $route->getName())) {
                $this->assertContains($route->getName(), ['admin.stats', 'admin.usage', 'admin.tools', 'admin.campaigns']);
                $this->assertSame(['GET', 'HEAD'], $route->methods());
            }
        }
    }

    public function test_removed_or_unassigned_rights_deny_access_and_legacy_rights_stay_scoped(): void
    {
        $admin = User::factory()->delegatedAdmin()->create();
        foreach ([null, [], ['unknown'], ['unexpected' => 'view_stats'], 'invalid', json_encode(['view_stats'])] as $rights) {
            $admin->forceFill(['admin_privileges' => $rights])->save();
            $this->actingAs($admin->fresh());
            $this->get(route('admin.users'))->assertForbidden();
            if ($rights === json_encode(['view_stats'])) {
                $this->get(route('admin.stats'))->assertOk();
            } else {
                $this->get(route('admin.dashboard'))->assertForbidden();
                $this->get(route('admin.stats'))->assertForbidden();
            }
        }
        $admin->forceFill(['role' => 'user', 'admin_privileges' => ['view_stats']])->save();
        $this->actingAs($admin->fresh())->get(route('admin.stats'))->assertForbidden();
    }

    public function test_revocation_takes_effect_on_the_next_request_of_the_same_session(): void
    {
        $admin = User::factory()->delegatedAdmin('view_stats')->create();
        $this->withSession([Auth::guard('web')->getName() => $admin->id])->get(route('admin.stats'))->assertOk();
        $admin->forceFill(['admin_privileges' => []])->save();
        Auth::forgetGuards();
        $this->get(route('admin.stats'))->assertForbidden();
    }

    public function test_other_delegations_only_open_the_selected_functions(): void
    {
        $reader = User::factory()->delegatedAdmin('view_deleted')->create();
        $this->actingAs($reader)->get(route('admin.dashboard'))->assertRedirect(route('admin.deleted-accounts'));
        $this->get(route('admin.deleted-accounts'))->assertOk()->assertDontSee(route('admin.blocked-emails.index'), false);
        $this->post(route('admin.accounts.restore', $reader))->assertForbidden();

        $granter = User::factory()->delegatedAdmin('grant_premium')->create();
        $this->actingAs($granter)->get(route('admin.premium.create'))->assertOk()->assertSee(route('admin.subscriptions.provider.grant'), false);
        $this->get(route('admin.subscriptions'))->assertForbidden();

        $manager = User::factory()->delegatedAdmin('manage_users')->create();
        $this->actingAs($manager)->get(route('admin.users'))->assertOk();
        $this->get(route('admin.stats'))->assertForbidden();
        $this->delete(route('admin.users.delete', $reader))->assertForbidden();
    }

    public function test_a_delegated_administrator_cannot_claim_the_reserved_address_in_their_profile(): void
    {
        config(['admin.principal_admin.email' => 'principal@example.test']);
        $admin = User::factory()->delegatedAdmin('view_stats')->create();
        $originalEmail = $admin->email;
        $this->actingAs($admin)->put(route('profile.update'), [
            'name' => $admin->name, 'email' => 'principal@example.test',
        ])->assertSessionHasErrors('email');
        $this->assertSame($originalEmail, $admin->fresh()->email);
        $this->assertFalse($admin->fresh()->isPrincipalAdmin());
    }
}
