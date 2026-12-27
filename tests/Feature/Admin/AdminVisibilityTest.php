<?php

namespace Tests\Feature\Admin;

use App\Models\Ad;
use App\Models\Comment;
use App\Models\User;
use App\Services\HomeProviderDiscoveryService;
use App\Services\SavedSearchService;
use App\Services\UserPresence;
use App\Support\AccountSecurityActivity;
use App\Support\PublicHomepageSelection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AdminVisibilityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        config(['feed.hidden_author_ids' => []]);
    }

    public function test_admin_is_hidden_by_default_from_every_directory_feed_search_and_direct_link(): void
    {
        $admin = $this->provider();
        $other = $this->provider(false);
        $offer = $this->ad($admin, 'Annonce interne');
        $offer->forceFill(['is_boosted' => true, 'boost_end' => now()->addDay()])->save();
        $public = $this->ad($other, 'Travaux de plomberie');
        $viewer = User::factory()->create(['city' => 'Mamoudzou', 'country' => 'Mayotte', 'is_active' => true]);
        $viewer->savedAds()->attach([$offer->id, $public->id]);
        $demand = $this->ad($viewer, 'Besoin de plomberie', 'demande');
        $this->assertTrue($admin->fresh()->isInvisibleAdmin());
        $this->assertFalse($other->fresh()->isInvisibleAdmin());
        $this->assertEquals([$other->id], PublicHomepageSelection::featuredProviders()->get()->modelKeys());
        $this->assertEquals([$other->id], app(HomeProviderDiscoveryService::class)
            ->discover($viewer, 'Mamoudzou', 'Mayotte')['profiles']->pluck('id')->all());
        $this->get(route('providers.index'))->assertOk()->assertDontSee($admin->name)->assertSee($other->name);
        $this->get(route('sitemap'))->assertOk()->assertDontSee('<loc>'.route('profile.public', $admin).'</loc>', false)
            ->assertDontSee('<loc>'.route('ads.show', $offer).'</loc>', false)
            ->assertSee('<loc>'.route('profile.public', $other).'</loc>', false);
        $this->get(route('profile.public', $admin))->assertNotFound();
        $this->get(route('ads.show', $offer))->assertNotFound();
        $this->postJson(route('profile.share.record', $admin), ['platform' => 'copy'])->assertNotFound();
        $this->actingAs($viewer);
        $this->get(route('feed'))->assertOk()->assertDontSee($admin->name)->assertDontSee($offer->title);
        $this->getJson(route('feed.filter-ads', ['format' => 'json']))->assertOk()
            ->assertJsonMissing(['title' => $offer->title])->assertJsonFragment(['title' => $public->title]);
        $this->get(route('profile.public', $admin))->assertNotFound();
        $this->get(route('ads.show', $offer))->assertNotFound();
        $this->getJson(route('users.search', ['q' => 'Plombier']))->assertOk()
            ->assertJsonMissing(['id' => $admin->id])->assertJsonFragment(['id' => $other->id]);
        $this->getJson(route('feed.professionals', ['format' => 'json']))->assertOk()
            ->assertJsonMissing(['name' => $admin->name])->assertJsonFragment(['name' => $other->name]);
        $this->getJson(route('demand.matching.api', $demand))->assertOk()->assertDontSee($admin->name);
        $this->get(route('demand.matching', $demand))->assertOk()->assertDontSee($admin->name)->assertSee($other->name);
        $this->get(route('saved-ads.index'))->assertOk()->assertDontSee($offer->title)->assertSee($public->title);
        $this->postJson(route('messages.create.conversation'), ['recipient_id' => $admin->id, 'message' => 'Bonjour'])->assertNotFound();
        $this->postJson(route('service-orders.store', $offer))->assertNotFound();
        $this->assertFalse(app(SavedSearchService::class)->canFollowProvider($viewer, $admin));
        $this->assertTrue($admin->ads()->whereKey($offer)->exists());
    }

    public function test_visibility_is_opt_in_reversible_and_only_changes_the_current_admin(): void
    {
        $admin = $this->provider();
        $second = User::factory()->delegatedAdmin('view_security_activity')->create();
        $member = User::factory()->create();
        $offer = $this->ad($admin, 'Travaux de plomberie');
        $url = route('settings.admin-visibility');
        $this->actingAs($member)->get(route('settings.index'))->assertOk()->assertDontSee($url);
        $this->postJson($url, ['visible' => 1, 'user_id' => $admin->id])->assertForbidden();
        $this->actingAs($admin)->get(route('settings.index'))->assertOk()->assertSee('Mode invisible activé');
        $this->get(route('admin.security-activity'))->assertOk()->assertSee('Désactiver le mode invisible')
            ->assertSee('name="visible" value="1"', false);
        $this->get(route('ads.myads'))->assertOk()->assertSee('Mode invisible activé')->assertSee($offer->title);
        $this->postJson($url, [])->assertUnprocessable();
        $this->post($url, ['visible' => 1, 'user_id' => $second->id])->assertRedirect();
        $this->assertFalse($admin->fresh()->isInvisibleAdmin());
        $this->get(route('admin.security-activity'))->assertOk()->assertSee('Rendre mon profil invisible')
            ->assertSee('name="visible" value="0"', false);
        $this->assertTrue($second->fresh()->isInvisibleAdmin());
        $this->assertTrue(PublicHomepageSelection::featuredProviders()->whereKey($admin)->exists());
        $this->actingAs($member)->get(route('profile.public', $admin))->assertOk()->assertSee($admin->name);
        $this->get(route('ads.show', $offer))->assertOk()->assertSee($offer->title);
        $this->get(route('providers.index'))->assertOk()->assertSee($admin->name);
        $this->actingAs($admin)->post($url, ['visible' => 0])->assertRedirect();
        $this->post($url, ['visible' => 0])->assertRedirect();
        $this->post(route('settings.privacy'), ['profile_public' => 1])->assertRedirect();
        $this->assertTrue($admin->fresh()->isInvisibleAdmin());
        $this->get(route('profile.show'))->assertOk()->assertSee('Mode invisible activé')->assertDontSee('Partager mon profil');
        $this->actingAs($member)->get(route('profile.public', $admin))->assertNotFound();
        $this->get(route('ads.show', $offer))->assertNotFound();
    }

    public function test_masking_removes_presence_for_all_tabs_but_preserves_the_security_journal(): void
    {
        $admin = $this->provider();
        $viewer = User::factory()->create();
        $url = route('admin.security-activity');
        $presence = app(UserPresence::class);
        $this->actingAs($admin)->post(route('settings.admin-visibility'), ['visible' => 1])->assertRedirect();
        $presence->heartbeat($admin->fresh(), 'session1', 'tab-a', 1, true);
        $presence->heartbeat($admin->fresh(), 'session2', 'tab-b', 1, true);
        // A visible principal remains online in conversations, outside the audience count.
        $conversation = (object) ['id' => 1, 'user1_id' => $viewer->id, 'user2_id' => $admin->id, 'is_blocked' => false];
        $this->assertSame('online', $presence->forConversations(collect([$conversation]), $viewer->id)[1]['state']);
        $this->getJson($url)->assertJsonPath('online', 0);
        AccountSecurityActivity::record('login', 'password', 'success', $admin->id);
        $this->post(route('settings.admin-visibility'), ['visible' => 0])->assertRedirect();
        $presence->heartbeat($admin->fresh(), 'session1', 'tab-a', 2, true);
        $this->assertDatabaseMissing('user_presence_leases', ['user_id' => $admin->id]);
        $this->getJson($url)->assertJsonPath('online', 0)->assertDontSee($admin->email);
        $this->assertSame('hidden', $presence->forConversations(collect([$conversation]), $viewer->id)[1]['state']);
        $this->get($url)->assertViewHas('eventCount', 1)->assertViewHas('events', fn ($list) => $list->first()->sole()->user_id === $admin->id);
    }

    public function test_existing_public_discussions_and_saved_alerts_stop_exposing_an_invisible_admin(): void
    {
        $admin = $this->provider();
        $member = User::factory()->create(['name' => 'Élodie Martin']);
        $ad = $this->ad($member, 'Discussion publique');
        $parent = Comment::create(['ad_id' => $ad->id, 'user_id' => $member->id, 'content' => 'Texte public']);
        foreach ([null, $parent->id] as $parentId) {
            Comment::create(['ad_id' => $ad->id, 'user_id' => $admin->id, 'parent_id' => $parentId, 'content' => 'Texte interne']);
        }
        app(SavedSearchService::class)->saveProviderAlert($member, $admin);
        $this->getJson(route('comments.index', $ad))->assertOk()->assertJsonPath('total', 1)
            ->assertJsonPath('comments.0.user.initial', 'É')
            ->assertDontSee('Texte interne')->assertSee('Texte public');
        $this->get(route('ads.show', $ad))->assertOk()->assertDontSee($admin->name)->assertDontSee('Texte interne');
        $this->actingAs($member)->get(route('saved-searches.index'))->assertOk()->assertDontSee($admin->name);
        $this->assertSame(1, $member->savedSearches()->count());
        $this->assertSame(3, $ad->comments()->count());
    }

    public function test_admin_explicitly_leaving_invisible_mode_does_not_override_a_private_profile(): void
    {
        $admin = $this->provider();
        $admin->update(['profile_public' => false]);
        $this->actingAs($admin)->post(route('settings.admin-visibility'), ['visible' => true])->assertRedirect();
        $this->assertFalse($admin->fresh()->hasPublicProfile());
        $this->actingAs(User::factory()->create())->get(route('profile.public', $admin))->assertNotFound();
        $this->get(route('providers.index'))->assertOk()->assertDontSee($admin->name);
    }

    private function provider(bool $admin = true): User
    {
        $factory = User::factory();

        return ($admin ? $factory->principalAdmin() : $factory)->create([
            'name' => $admin ? 'Gestion Discrete' : 'Atelier Public',
            'is_active' => true, 'profile_public' => true, 'user_type' => 'professionnel',
            'profession' => 'Plombier', 'is_service_provider' => true, 'city' => 'Mamoudzou',
            'country' => 'Mayotte', 'bio' => 'Installation et entretien des équipements sanitaires à domicile.',
            'avatar' => 'avatars/test.png', 'pro_service_categories' => ['Plombier'],
        ]);
    }

    private function ad(User $user, string $title, string $type = 'offre'): Ad
    {
        return Ad::create(['user_id' => $user->id, 'title' => $title, 'description' => 'Réparation de la plomberie.',
            'category' => 'Plombier', 'city' => 'Mamoudzou', 'country' => 'Mayotte', 'location' => 'Mamoudzou',
            'service_type' => $type, 'status' => 'active', 'visibility' => 'public']);
    }
}
