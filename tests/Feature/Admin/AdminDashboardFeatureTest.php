<?php

namespace Tests\Feature\Admin;

use App\Models\Ad;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminDashboardFeatureTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_dashboard_cards_and_export_have_real_destinations(): void
    {
        $admin = User::factory()->principalAdmin()->create();

        $response = $this->actingAs($admin)->get(route('admin.dashboard'));

        $response->assertOk();
        $response->assertSee(route('admin.users'), false);
        $response->assertSee(route('admin.ads'), false);
        $response->assertSee(route('admin.users', ['status' => 'verified']), false);
        $response->assertSee(route('admin.verifications'), false);
        $response->assertSee(route('admin.service-orders.index'), false);
        $response->assertSee(route('admin.export'), false);
        $response->assertSee('id="adminFeedReturn"', false);
        $response->assertSee(route('feed'), false);
    }

    public function test_latest_ads_show_the_full_title_category_author_and_status(): void
    {
        $admin = User::factory()->principalAdmin()->create();
        $author = User::factory()->create();
        $ad = Ad::create([
            'user_id' => $author->id,
            'title' => 'CYBER-NOVA – Aide aux démarches administratives',
            'category' => 'Photocopie, préparation de documents et autres activités spécialisées de soutien de bureau',
            'description' => 'Accompagnement à distance.',
            'location' => 'Mamoudzou',
            'service_type' => 'offre',
            'status' => 'pending',
            'visibility' => 'public',
        ]);

        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()
            ->assertSeeInOrder([
                'Dernières annonces', route('admin.ads.show', $ad), $ad->title, 'En attente',
                $ad->category, route('profile.public', $author), $author->name,
                route('admin.users.show', $author), 'Voir toutes les annonces',
            ]);
    }

    public function test_admin_can_export_the_platform_data_as_csv(): void
    {
        $admin = User::factory()->principalAdmin()->create([
            'name' => 'Administrateur Export',
        ]);

        $response = $this->actingAs($admin)->get(route('admin.export'));

        $response->assertOk();
        $response->assertHeader('content-type', 'text/csv; charset=UTF-8');

        $content = $response->streamedContent();

        $this->assertStringContainsString('Type;ID;', $content);
        $this->assertStringContainsString('Administrateur Export', $content);
    }

    public function test_non_admin_cannot_export_platform_data(): void
    {
        $user = User::factory()->create(['role' => 'user']);

        $this->actingAs($user)
            ->get(route('admin.export'))
            ->assertForbidden();
    }
}
