<?php

namespace Tests\Feature\ServiceProvider;

use App\Models\Ad;
use App\Models\User;
use App\Models\UserService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ServiceProviderOnboardingFeatureTest extends TestCase
{
    use RefreshDatabase;

    public function test_particular_user_has_a_single_entry_point_to_activate_provider_profile(): void
    {
        $user = User::factory()->completeForVerification()->create([
            'user_type' => 'particulier',
            'account_type' => 'particulier',
            'is_service_provider' => false,
            'identity_verified' => true,
        ]);

        $this->actingAs($user)
            ->get(route('profile.show'))
            ->assertOk()
            ->assertSee('Activer mon profil prestataire')
            ->assertSee(route('service-provider.start'), false);

        $activationUrl = route('profile.show', ['activer_prestataire' => 1]);
        $this->get(route('service-provider.start'))->assertRedirect($activationUrl);

        // Background session requests can run between the redirect and the profile page.
        $this->get('/auth/session-activity')->assertOk();
        $this->get($activationUrl)
            ->assertOk()
            ->assertSee('openProviderOnboarding', false)
            ->assertSee("modalElement.dataset.startAt = 'categories'", false)
            ->assertSee('Choisir mon statut professionnel')
            ->assertSee('becomeProviderModal', false);
        $this->getJson(route('service-provider.my-services'))->assertOk()
            ->assertJsonPath('success', true)->assertJsonCount(0, 'services')
            ->assertJsonStructure(['categories' => ['*' => ['icon', 'color', 'subcategories']]]);
    }

    public function test_provider_activation_entry_point_guides_incomplete_and_unverified_users(): void
    {
        $incomplete = User::factory()->create([
            'user_type' => 'particulier',
            'account_type' => 'particulier',
            'is_service_provider' => false,
        ]);

        $this->actingAs($incomplete)
            ->get(route('service-provider.start'))
            ->assertRedirect(route('profile.edit', ['parcours' => 'prestataire']))
            ->assertSessionMissing('error');

        $unverified = User::factory()->completeForVerification()->create([
            'user_type' => 'particulier',
            'account_type' => 'particulier',
            'is_service_provider' => false,
            'identity_verified' => false,
            'is_verified' => false,
        ]);

        $this->actingAs($unverified)
            ->get(route('service-provider.start'))
            ->assertRedirect(route('verification.index', ['parcours' => 'prestataire']))
            ->assertSessionMissing('error');

        $this->get(route('profile.show', ['activer_prestataire' => 1]))
            ->assertOk()
            ->assertDontSee('openProviderOnboarding', false);
    }

    public function test_saving_the_guided_profile_resumes_activation_but_normal_edits_stay_independent(): void
    {
        $user = User::factory()->completeForVerification()->create([
            'user_type' => 'particulier', 'account_type' => 'particulier', 'is_service_provider' => false,
            'identity_verified' => false, 'is_verified' => false, 'phone' => null,
        ]);
        $flow = ['parcours' => 'prestataire'];
        $edit = route('profile.edit', $flow);
        $update = route('profile.update', $flow);
        $this->actingAs($user)->get($edit)->assertOk()
            ->assertSee('data-provider-step="1"', false)->assertSee($update, false)
            ->assertSee('Enregistrer et continuer')->assertDontSee('Zone dangereuse')
            ->assertDontSee('class="workbench"', false);
        $this->from($edit)->put($update, ['email' => 'incorrect'])->assertRedirect($edit)->assertSessionHasErrors('email');
        $profile = $user->only(['name', 'email']);
        $this->put($update, $profile)->assertRedirect(route('service-provider.start'));
        $this->get(route('service-provider.start'))->assertRedirect($edit);

        $this->put($update, $profile + ['phone' => '+33612345678'])->assertRedirect(route('service-provider.start'));
        $identity = $this->followingRedirects()->get(route('service-provider.start'))->assertOk()
            ->assertSee('data-provider-step="2"', false)->assertDontSee('class="workbench"', false)
            ->assertDontSee('aria-label="Mon espace particulier"', false)
            ->assertDontSee('openProviderOnboarding', false);
        $this->assertMatchesRegularExpression('/data-header-pro-mobile\s+aria-current="page"/', $identity->getContent());
        $this->assertFalse((bool) $user->fresh()->is_service_provider);
        $this->assertDatabaseCount('user_services', 0);

        $this->get(route('profile.edit'))->assertOk()->assertDontSee('data-provider-step', false)
            ->assertSee('Zone dangereuse');
        $this->put(route('profile.update'), $profile)->assertRedirect(route('profile.show'));
    }

    public function test_active_provider_entry_point_opens_service_management(): void
    {
        $provider = User::factory()->create([
            'user_type' => 'particulier',
            'account_type' => 'particulier',
            'is_service_provider' => true,
        ]);

        $this->actingAs($provider)
            ->get(route('service-provider.start'))
            ->assertRedirect(route('service-provider.mes-services'));
    }

    public function test_provider_onboarding_updates_profile_services_without_creating_an_ad(): void
    {
        Storage::fake('public');

        $user = User::factory()->completeForVerification()->create([
            'user_type' => 'particulier',
            'account_type' => 'particulier',
            'is_service_provider' => false,
            'identity_verified' => true,
        ]);

        $this->actingAs($user);

        $profileResponse = $this->post(route('service-provider.update-profile-fields'), [
            'name' => 'Amina Services',
            'phone' => '+262639000000',
            'city' => 'Mamoudzou',
            'country' => 'Mayotte',
            'address' => 'Rue du Commerce',
            'postal_code' => '97600',
            'bio' => 'Services a domicile pour particuliers.',
            'avatar' => $this->fakeAvatarUpload(),
        ], ['Accept' => 'application/json']);

        $profileResponse->assertOk()->assertJson(['success' => true]);

        $user->refresh();
        $this->assertNotNull($user->avatar);
        Storage::disk('public')->assertExists($user->avatar);

        $registerResponse = $this->postJson(route('service-provider.register'), [
            'enforce_profile_completion' => true,
            'services' => [
                [
                    'main_category' => 'Nettoyage & Entretien',
                    'subcategory' => 'Femme/Homme de ménage',
                    'experience_years' => 2,
                    'description' => 'Menage regulier et ponctuel.',
                ],
            ],
        ]);

        $registerResponse->assertOk()
            ->assertJson([
                'success' => true,
                'is_service_provider' => true,
                'has_subscription' => false,
            ]);

        $user->refresh();

        $this->assertTrue($user->is_service_provider);
        $this->assertTrue($user->profile_completed);
        $this->assertTrue($user->pro_onboarding_completed);
        $this->assertSame('particulier', $user->user_type);
        $this->assertSame('particulier', $user->account_type);
        $this->assertTrue($user->isParticulierPrestataire());
        $this->assertSame('Nettoyage & Entretien', $user->service_category);
        $this->assertSame(['Femme/Homme de ménage'], $user->service_subcategories);
        $this->assertSame(['Nettoyage & Entretien'], $user->pro_service_categories);
        $this->assertSame('Femme/Homme de ménage', $user->profession);

        $this->assertDatabaseHas('user_services', [
            'user_id' => $user->id,
            'main_category' => 'Nettoyage & Entretien',
            'subcategory' => 'Femme/Homme de ménage',
            'is_active' => true,
        ]);

        $this->assertSame(1, UserService::where('user_id', $user->id)->count());
        $this->assertSame(0, Ad::where('user_id', $user->id)->count());
        $this->getJson(route('service-provider.my-services'))->assertOk()
            ->assertJsonCount(1, 'services')->assertJsonPath('services.0.subcategory', 'Femme/Homme de ménage');

        $this->post(route('logout'))->assertRedirect();
        $this->assertGuest();
        $this->post(route('login.attempt'), [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect(route('feed'));
        $this->assertAuthenticatedAs($user);

        $this->get(route('profile.show'))
            ->assertOk()
            ->assertSee('Particulier prestataire non professionnel')
            ->assertSee('Gérer mes services')
            ->assertDontSee('Activer mon profil prestataire');

        $this->get(route('feed'))
            ->assertOk()
            ->assertViewHas('pkRole', 'provider')
            ->assertSee('<span class="user-type-badge">Particulier prestataire</span>', false);

        $this->get(route('service-provider.start'))
            ->assertRedirect(route('service-provider.mes-services'));
        $this->get(route('service-provider.mes-services'))
            ->assertOk()
            ->assertSee('Prestataire actif')
            ->assertSee(route('pro.account-status'), false)
            ->assertSee('Femme/Homme de ménage');

        $this->get(route('profile.public', $user))
            ->assertOk()
            ->assertSee('Particulier prestataire non professionnel');
    }

    public function test_provider_registration_can_require_completed_profile(): void
    {
        $user = User::factory()->create([
            'phone' => null,
            'city' => null,
            'country' => null,
            'avatar' => null,
        ]);

        $this->actingAs($user);

        $response = $this->postJson(route('service-provider.register'), [
            'enforce_profile_completion' => true,
            'services' => [
                [
                    'main_category' => 'Nettoyage & Entretien',
                    'subcategory' => 'Femme/Homme de ménage',
                ],
            ],
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->assertContains('Photo de profil', $response->json('missing_profile_fields'));

        $this->assertFalse($user->fresh()->is_service_provider);
    }

    public function test_completed_but_unverified_user_cannot_become_a_provider(): void
    {
        $user = User::factory()->completeForVerification()->create([
            'user_type' => 'particulier',
            'account_type' => 'particulier',
            'is_service_provider' => false,
            'identity_verified' => false,
            'is_verified' => false,
        ]);

        $this->actingAs($user);

        $this->get(route('profile.show'))
            ->assertOk()
            ->assertSee('Vérifier mon profil')
            ->assertSee('Activer mon profil prestataire')
            ->assertSee(route('service-provider.start'), false)
            ->assertDontSee('data-bs-target="#becomeProviderModal"', false);

        $response = $this->postJson(route('service-provider.register'), [
            'services' => [[
                'main_category' => 'Nettoyage & Entretien',
                'subcategory' => 'Femme/Homme de ménage',
            ]],
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('profile_verification_required', true)
            ->assertJsonPath('redirect', route('verification.index'));

        $this->assertFalse($user->fresh()->is_service_provider);
        $this->assertDatabaseCount('user_services', 0);
    }

    private function fakeAvatarUpload(): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'avatar_');
        file_put_contents($path, base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/p9sAAAAASUVORK5CYII='
        ));

        return new UploadedFile($path, 'avatar.png', 'image/png', null, true);
    }
}
