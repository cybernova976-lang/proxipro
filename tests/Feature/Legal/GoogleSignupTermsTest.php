<?php

namespace Tests\Feature\Legal;

use App\Models\Setting;
use App\Models\TermsAcceptance;
use App\Models\TermsVersion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Socialite\Facades\Socialite;
use Mockery;
use Tests\TestCase;

/**
 * Personne n'est dispensé d'accepter les conditions : un compte ouvert avec Google
 * n'a coché aucune case, il les accepte donc avant toute autre page, même quand
 * l'administrateur n'a publié aucune version. La preuve est enregistrée dans tous les cas.
 */
class GoogleSignupTermsTest extends TestCase
{
    use RefreshDatabase;

    private function googleReturns(string $email, string $id = 'google-nouveau-1'): void
    {
        $socialUser = Mockery::mock();
        $socialUser->shouldReceive('getEmail')->andReturn($email);
        $socialUser->shouldReceive('getId')->andReturn($id);
        $socialUser->shouldReceive('getName')->andReturn('Membre Google');
        $socialUser->shouldReceive('getNickname')->andReturn(null);
        $socialUser->shouldReceive('getAvatar')->andReturn(null);
        $driver = Mockery::mock();
        $driver->shouldReceive('user')->andReturn($socialUser);
        Socialite::shouldReceive('driver')->with('google')->andReturn($driver);
    }

    public function test_a_google_sign_up_accepts_the_terms_before_anything_else_even_without_a_published_version(): void
    {
        $this->assertNull(TermsVersion::current());
        $this->googleReturns('nouveau.google@example.test');

        $this->get(route('social.callback', ['provider' => 'google']))
            ->assertRedirect(route('terms.accept.show'))
            ->assertSessionHas('url.intended', route('feed'))
            ->assertSessionMissing('show_provider_welcome');
        $member = User::where('email', 'nouveau.google@example.test')->sole();
        $this->assertAuthenticatedAs($member);
        $this->assertNull($member->terms_accepted_at);

        // Aucune autre page tant que les conditions ne sont pas acceptées.
        $this->get(route('feed'))->assertRedirect(route('terms.accept.show'));
        $this->get(route('service-orders.index'))->assertRedirect(route('terms.accept.show'));
        $this->getJson(route('service-orders.index'))->assertStatus(409)
            ->assertJson(['reason' => 'terms_required', 'accept_url' => route('terms.accept.show')]);
        // Ce qui reste ouvert : lire les textes, écrire au support.
        $this->get(route('legal.terms'))->assertOk();
        $this->get(route('legal.privacy'))->assertOk();
        $this->get(route('contact.index'))->assertOk();

        $this->get(route('terms.accept.show'))->assertOk()
            ->assertSee('Une dernière étape')
            ->assertSee('nouveau.google@example.test')
            ->assertSee('href="'.route('legal.terms').'"', false)
            ->assertSee('href="'.route('legal.privacy').'"', false)
            ->assertSee('name="accept"', false)
            ->assertSee("J'accepte et je continue", false)
            ->assertDontSee('data-terms-later', false)
            ->assertDontSee('ont changé');

        // Sans cocher la case, rien n'est enregistré.
        $this->from(route('terms.accept.show'))->post(route('terms.accept.store'))
            ->assertRedirect(route('terms.accept.show'))
            ->assertSessionHasErrors(['accept' => 'Cochez la case pour accepter les conditions.']);
        $this->assertNull($member->fresh()->terms_accepted_at);

        // Case cochée : la preuve est gardée, puis l'accueil Google habituel s'affiche
        // sur la dernière page demandée.
        $this->post(route('terms.accept.store'), ['accept' => '1'])
            ->assertRedirect(route('service-orders.index'))
            ->assertSessionHas('success', 'Bienvenue ! Votre compte a été créé via Google.')
            ->assertSessionHas('show_provider_welcome', true);
        $member->refresh();
        $this->assertNotNull($member->terms_accepted_at);
        $this->assertSame(config('legal.terms_updated'), $member->terms_accepted_version);
        $this->assertSame('127.0.0.1', $member->terms_accepted_ip);
        $this->assertSame(0, TermsAcceptance::count());

        $this->get(route('service-orders.index'))->assertOk();
        $this->get(route('terms.accept.show'))->assertRedirect(route('feed'));

        // L'administrateur voit l'acceptation sur la fiche du membre.
        $this->actingAs(User::factory()->create(['role' => 'admin', 'terms_accepted_at' => now()]))
            ->get(route('admin.users.show', $member->id))->assertOk()
            ->assertSee('Texte du '.config('legal.terms_updated').' accepté le '.now()->format('d/m/Y'));
    }

    public function test_neither_the_pause_nor_a_future_date_exempts_a_google_sign_up(): void
    {
        $version = TermsVersion::create([
            'version' => '2026-12-15', 'effective_at' => now()->addDays(15),
            'summary' => 'Une version annoncée à l’avance.',
        ]);
        TermsVersion::forgetCurrent();
        TermsVersion::setPaused(true);
        $this->googleReturns('google.pause@example.test', 'google-pause');

        $this->get(route('social.callback', ['provider' => 'google']))->assertRedirect(route('terms.accept.show'));
        $this->get(route('service-orders.index'))->assertRedirect(route('terms.accept.show'));
        $this->post(route('terms.accept.store'), ['accept' => '1'])->assertRedirect(route('service-orders.index'));

        $acceptance = TermsAcceptance::sole();
        $member = User::where('email', 'google.pause@example.test')->sole();
        $this->assertSame([$member->id, $version->id, 'google'], [$acceptance->user_id, $acceptance->terms_version_id, $acceptance->source]);
        $this->assertSame($version->id, (int) $member->accepted_terms_version_id);
        $this->assertSame('2026-12-15', $member->terms_accepted_version);
        $this->get(route('service-orders.index'))->assertOk();
    }

    public function test_an_existing_google_member_who_never_accepted_is_asked_at_the_next_visit(): void
    {
        $member = User::factory()->create(['provider' => 'google', 'provider_id' => 'google-ancien']);

        $this->actingAs($member)->get(route('service-orders.index'))->assertRedirect(route('terms.accept.show'));
        $this->actingAs($member)->get(route('terms.accept.show'))->assertOk()->assertSee('Une dernière étape');
        $this->actingAs($member)->post(route('terms.accept.store'), ['accept' => '1'])
            ->assertRedirect(route('service-orders.index'))
            ->assertSessionHas('success', 'Merci : vous avez accepté les conditions d’utilisation.')
            ->assertSessionMissing('show_provider_welcome');

        $this->assertNotNull($member->fresh()->terms_accepted_at);
        $this->actingAs($member->fresh())->get(route('service-orders.index'))->assertOk();
    }

    public function test_a_google_member_who_already_accepted_logs_in_directly(): void
    {
        User::factory()->create([
            'email' => 'deja.accepte@example.test', 'provider' => 'google', 'provider_id' => 'google-7',
            'terms_accepted_at' => now()->subDay(),
        ]);
        $this->googleReturns('deja.accepte@example.test', 'google-7');

        $this->get(route('social.callback', ['provider' => 'google']))
            ->assertRedirect(route('feed'))
            ->assertSessionHas('success', 'Connexion réussie via Google !');
        $this->get(route('service-orders.index'))->assertOk();
    }

    public function test_an_email_sign_up_keeps_the_proof_even_without_a_published_version(): void
    {
        Mail::fake();
        Setting::set('email_verification_enabled', '0');

        $this->post(route('register'), [
            'account_type' => 'particulier', 'firstname' => 'Inès', 'lastname' => 'Durand',
            'email' => 'ines.preuve@example.test', 'country' => 'France', 'city' => 'Paris',
            'password' => 'mot-de-passe-solide-2026', 'password_confirmation' => 'mot-de-passe-solide-2026',
            'terms' => '1', 'website_url' => '',
        ])->assertRedirect();

        $member = User::where('email', 'ines.preuve@example.test')->sole();
        $this->assertNotNull($member->terms_accepted_at);
        $this->assertSame(config('legal.terms_updated'), $member->terms_accepted_version);
        $this->assertFalse($member->needsInitialTermsAcceptance());
        $this->actingAs($member)->get(route('service-orders.index'))->assertOk();
    }

    public function test_the_google_buttons_say_that_continuing_means_accepting_the_terms(): void
    {
        foreach (['login', 'register'] as $page) {
            $this->get(route($page))->assertOk()
                ->assertSee('En continuant avec Google, vous acceptez les', false)
                ->assertSee('data-google-terms-notice', false)
                ->assertSeeInOrder(['data-google-terms-notice', 'href="'.route('legal.terms').'"', 'href="'.route('legal.privacy').'"'], false);
        }
    }
}
