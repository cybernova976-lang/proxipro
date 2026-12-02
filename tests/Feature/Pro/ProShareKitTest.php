<?php

namespace Tests\Feature\Pro;

use App\Models\ProfileView;
use App\Models\User;
use App\Services\ProfileShareKit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * « Me faire connaître » : kit de partage du prestataire (lien, QR code, affichette).
 */
class ProShareKitTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_provider_gets_their_link_qr_code_message_and_a_single_primary_button(): void
    {
        $provider = $this->provider();

        $html = $this->actingAs($provider)->get(route('pro.share-kit'))->assertOk()->getContent();
        $menu = $this->between($html, 'id="proSidebar"', '</aside>');
        $main = $this->between($html, 'id="proMain"', '</main>');
        $profileUrl = route('profile.public', $provider->id);

        // L'entrée du menu est rangée avec ce qui sert à trouver des clients, et elle est active.
        $this->assertMatchesRegularExpression('#href="'.preg_quote(route('pro.share-kit'), '#').'"[^>]*data-pro-nav="share-kit"#', $menu);
        $this->assertSame(1, substr_count($menu, 'aria-current="page"'));

        // Lien à copier, message prêt à envoyer, QR code affiché, affichette à télécharger.
        $this->assertStringContainsString('value="'.$profileUrl.'"', $main);
        $this->assertStringContainsString('vous pourrez me contacter directement : '.$profileUrl, $main);
        $this->assertStringContainsString('Atelier du Lagon', $main);
        $this->assertStringContainsString('Plombier · Mamoudzou', $main);
        $this->assertSame(2, substr_count($main, '<svg xmlns="http://www.w3.org/2000/svg"'));
        $this->assertStringContainsString('href="'.route('pro.share-kit.poster').'"', $main);
        $this->assertStringContainsString('data-share-kit-download="QR-code-Prokejem.png"', $main);

        // Un seul bouton plein sur la page ; aucun chiffre tant qu'aucune visite n'est mesurée.
        $this->assertSame(1, substr_count($main, 'btn-pro-primary'));
        $this->assertStringNotContainsString('data-share-kit-visits', $main);
    }

    public function test_the_qr_code_is_a_real_code_pointing_to_the_profile_with_the_qr_marker(): void
    {
        $provider = $this->provider();
        $kit = app(ProfileShareKit::class);

        $this->assertSame(route('profile.public', $provider->id).'?via=qr', $kit->qrUrl($provider));

        $svg = $kit->qrSvg($provider);
        $this->assertSame(1, preg_match('/viewBox="0 0 (\d+) \1"/', $svg, $match));
        // Taille d'un QR code : 17 + 4 × version, plus la marge blanche de 4 modules de chaque côté.
        // Chaque module mesure 10 unités : le dessin est à sa taille réelle, pour le PDF.
        $this->assertStringContainsString('width="'.$match[1].'" height="'.$match[1].'"', $svg);
        $modules = intdiv((int) $match[1], 10) - 8;
        $this->assertSame(0, ($modules - 17) % 4);
        $this->assertGreaterThanOrEqual(21, $modules);
        // Le repère du coin haut gauche commence par 7 modules sombres, juste après la marge.
        $this->assertStringContainsString('M40 40h70v10h-70z', $svg);
        $this->assertStringContainsString('<rect width="'.$match[1].'" height="'.$match[1].'" fill="#ffffff"/>', $svg);
    }

    public function test_the_poster_is_downloaded_as_a_pdf(): void
    {
        $response = $this->actingAs($this->provider())->get(route('pro.share-kit.poster'))->assertOk();

        $this->assertSame('application/pdf', $response->headers->get('content-type'));
        $this->assertStringContainsString('Affichette-Prokejem-atelier-du-lagon.pdf', (string) $response->headers->get('content-disposition'));
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_a_private_profile_has_nothing_to_share(): void
    {
        $provider = $this->provider(['profile_public' => false]);

        $html = $this->actingAs($provider)->get(route('pro.share-kit'))->assertOk()->getContent();
        $main = $this->between($html, 'id="proMain"', '</main>');

        $this->assertStringContainsString('data-share-kit-locked', $main);
        $this->assertStringContainsString('href="'.route('settings.index').'"', $main);
        $this->assertStringNotContainsString('<svg xmlns', $main);
        $this->assertStringNotContainsString(route('pro.share-kit.poster'), $main);

        $this->get(route('pro.share-kit.poster'))->assertRedirect(route('pro.share-kit'));
    }

    public function test_a_member_who_is_not_a_provider_is_sent_back_and_has_no_menu_entry(): void
    {
        $member = User::factory()->create(['account_type' => 'particulier', 'user_type' => 'particulier', 'is_service_provider' => false]);

        $this->actingAs($member)->get(route('pro.share-kit'))->assertRedirect(route('pro.dashboard'));
        $this->get(route('pro.share-kit.poster'))->assertRedirect(route('pro.dashboard'));

        $html = $this->get(route('pro.dashboard'))->assertOk()->getContent();
        $this->assertStringNotContainsString('data-pro-nav="share-kit"', $html);
    }

    public function test_visits_coming_from_the_qr_code_are_measured_and_shown_to_the_provider(): void
    {
        $provider = $this->provider();
        $browser = ['HTTP_USER_AGENT' => 'Mozilla/5.0 (Linux; Android 14) Chrome/130.0 Mobile Safari/537.36'];

        // Un visiteur arrive par le QR code, un autre par le lien simple, un troisième avec une marque inconnue.
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.20'] + $browser)
            ->get(route('profile.public', ['id' => $provider->id, 'via' => 'qr']))->assertOk();
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.21'] + $browser)
            ->get(route('profile.public', $provider->id))->assertOk();
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.22'] + $browser)
            ->get(route('profile.public', ['id' => $provider->id, 'via' => 'autre']))->assertOk();
        // Le même visiteur qui rescanne le même jour ne compte pas deux fois.
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.20'] + $browser)
            ->get(route('profile.public', ['id' => $provider->id, 'via' => 'qr']))->assertOk();

        $this->assertSame(3, ProfileView::where('profile_user_id', $provider->id)->count());
        $this->assertSame(1, ProfileView::where('profile_user_id', $provider->id)->where('source', 'qr')->count());
        $this->assertSame(2, ProfileView::where('profile_user_id', $provider->id)->whereNull('source')->count());

        $this->actingAs($provider)->get(route('pro.share-kit'))->assertOk()
            ->assertSee('data-share-kit-visits', false)
            ->assertSee('<strong>1</strong> visiteur est arrivé sur votre profil par votre QR code.', false);
    }

    private function provider(array $overrides = []): User
    {
        return User::factory()->create(array_merge([
            'account_type' => 'professionnel', 'user_type' => 'professionnel', 'is_service_provider' => true,
            'company_name' => 'Atelier du Lagon', 'profession' => 'Plombier', 'city' => 'Mamoudzou', 'profile_public' => true,
        ], $overrides));
    }

    private function between(string $html, string $start, string $end): string
    {
        $from = strpos($html, $start);
        $this->assertNotFalse($from, "« {$start} » introuvable.");

        return substr($html, $from, strpos($html, $end, $from) - $from);
    }
}
