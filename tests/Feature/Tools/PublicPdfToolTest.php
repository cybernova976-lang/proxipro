<?php

namespace Tests\Feature\Tools;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicPdfToolTest extends TestCase
{
    use RefreshDatabase;

    public function test_tools_are_discoverable_from_public_navigation_and_sitemap(): void
    {
        $hub = route('tools.index');
        $converter = route('tools.pdf-converter');
        $home = $this->get('/')->assertOk()->getContent();
        $this->assertGreaterThanOrEqual(3, substr_count($home, 'href="'.$hub.'"'));
        $this->get($hub)->assertOk()->assertSee('Documents et PDF')
            ->assertSee('Outils professionnels')->assertSee('Travaux et services')
            ->assertSeeInOrder([route('tools.pdf-editor'), $converter], false)->assertSee(route('quote-tool.landing'), false)
            ->assertSee(route('demand.create'), false);
        $this->get('/sitemap.xml')->assertOk()->assertSee($hub.'</loc>', false)
            ->assertSee(route('tools.pdf-editor').'</loc>', false)->assertSee($converter.'</loc>', false);
    }

    public function test_pdf_editor_is_local_with_a_separate_word_export_path(): void
    {
        $this->withoutVite();
        $url = route('tools.pdf-editor');
        $response = $this->get($url)->assertOk()->assertSee('Ouvrir mon PDF ou ma photo')
            ->assertSee('image/jpeg,image/png')->assertSee('La copie PDF conserve les proportions')
            ->assertSee('Télécharger le PDF')->assertSee('exemple-scan.pdf')
            ->assertSee('Remplacer ou effacer supprime les pixels du cadre')
            ->assertSee('sans texte sélectionnable')->assertSee('sans réduire la taille')
            ->assertSee('Aspect scanné')->assertSee('id="texture"', false)
            ->assertSee('id="inline-text"', false)->assertSee('Modifier le texte de l’image')
            ->assertSee('id="review-check"', false)->assertSee('J’ai vérifié cette zone')
            ->assertSee('id="review-summary"', false)
            ->assertSee('Cliquez sur une autre zone')->assertSee('en brouillon')
            ->assertDontSee('reste récupérable')
            ->assertSee(route('tools.pdf-converter'), false)->assertDontSee('multipart/form-data')
            ->assertDontSee('type="submit"', false)->assertDontSee('method="POST"', false);
        $policy = $response->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("connect-src 'self'", $policy);
        $this->assertStringContainsString("form-action 'none'", $policy);
        $this->get(route('tools.pdf-converter'))->assertOk()->assertSee($url, false);
        $this->post($url)->assertStatus(405);
    }

    public function test_public_converter_has_no_upload_route_and_no_external_script(): void
    {
        $this->withoutVite();
        $url = route('tools.pdf-converter');
        $response = $this->get($url)->assertOk()->assertSee('Choisir un fichier')
            ->assertSee('Télécharger le Word')->assertSee('id="transcript"', false)
            ->assertSee('exemple-scan.pdf')->assertDontSee('multipart/form-data')
            ->assertDontSee('type="submit"', false)->assertDontSee('method="POST"', false)
            ->assertDontSee('noindex')->assertDontSee('cdn.jsdelivr');
        $policy = $response->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("connect-src 'self'", $policy);
        $this->assertStringContainsString("form-action 'none'", $policy);
        $this->assertFileExists(public_path('exemples/exemple-scan.pdf'));
        $this->get('/tools/pdf-converter')->assertStatus(301)->assertRedirect($url);
        $this->post($url)->assertStatus(405);
        $this->post('/tools/pdf-converter')->assertStatus(405);
        $this->get('/tools/qr-generator')->assertRedirect(route('login'));
    }

    public function test_members_can_also_use_the_converter(): void
    {
        $this->withoutVite();
        $this->actingAs(User::factory()->create());
        $this->get('/outils')->assertOk()->assertSee('Mon espace');
        $this->get('/outils/pdf-en-word')->assertOk()->assertSee('Mon espace');
        $this->get('/outils/modifier-pdf')->assertOk()->assertSee('Mon espace');
    }
}
