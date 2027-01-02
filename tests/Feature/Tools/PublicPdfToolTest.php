<?php

namespace Tests\Feature\Tools;

use App\Models\User;
use App\Support\ToolCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicPdfToolTest extends TestCase
{
    use RefreshDatabase;

    public function test_scanner_alone_allows_its_own_camera_without_microphone(): void
    {
        $this->get(route('tools.scanner'))->assertOk()
            ->assertHeader('Permissions-Policy', 'camera=(self), microphone=(), geolocation=(self), payment=(self)')
            ->assertSee('id="scan-guide"', false)
            ->assertSee('id="scan-snap"', false)
            ->assertSee('id="scan-replace-camera"', false)
            ->assertSee('id="scan-replace-gallery"', false)
            ->assertSee('id="scan-identity"', false)
            ->assertSee('data-capture', false)
            ->assertSee('id="scan-series"', false)
            ->assertDontSee('Prise guidée')
            ->assertDontSee('id="scan-handsfree"', false)
            ->assertDontSee('id="scan-alert-corners"', false)
            ->assertSee('id="document-file" accept="image/jpeg,image/png,image/webp" multiple', false)
            ->assertSeeInOrder(['id="scan-strip"', 'id="scan-name"', 'id="file-save"', 'id="scan-editor"'], false)
            ->assertSee('id="scan-camera" accept="image/*" capture="environment"', false)
            ->assertSee('id="scan-retake"', false)
            ->assertSee('id="scan-pick"', false)
            ->assertSee('id="scan-batch"', false)
            ->assertSee('id="scan-sheet-view"', false)
            ->assertSee('id="scan-replacement"', false)
            ->assertSeeInOrder(['id="scan-sheet-canvas"', 'id="file-save"', 'id="scan-sheet-jpg"'], false)
            ->assertSee('data-mode="color"', false)
            ->assertDontSee('data-mode="mono"', false)
            ->assertDontSee('data-mode="original"', false)
            ->assertSee('id="scan-read"', false)
            ->assertSee('capture="environment"', false);
        foreach (['tools.index', 'tools.photo-editor'] as $name) {
            $this->get(route($name))->assertOk()
                ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=(self), payment=(self)');
        }
    }

    public function test_visitors_get_the_explained_invoice_journey_before_the_examples_and_outside_the_editor(): void
    {
        config(['einvoicing.partner.send' => false]);
        $guide = $this->get(route('tools.e-invoicing'))->assertOk()
            ->assertSeeInOrder(['<h1>Facturation électronique</h1>', 'sans ressaisie', 'Julien facture', 'Création',
                'Vérification', 'SUPER PDP', 'Le restaurant', 'Les impôts', 'Suivi dans Prokejem', 'id="exemples"'], false);
        $editor = $this->get(route('tools.create-invoice'))->assertOk()
            ->assertSeeInOrder(['href="#parcours-facture"', 'id="commercial-form"', '</form>', 'id="parcours-facture"', 'href="#commercial-form"'], false);
        foreach ([$guide, $editor] as $page) {
            $page->assertSeeInOrder([
                'Vous envoyez vos factures par e-mail', 'En France', '<strong>obligatoire</strong>',
                'entre entreprises', 'sauf exceptions', 'plateforme agréée par l’État', 'sans ressaisie', 'PME et micro-entreprises',
                '<time datetime="2026-09-01">Depuis le 1er septembre 2026</time>',
                'pouvoir <strong>recevoir</strong>', 'même si tous vos clients sont des particuliers',
                '<time datetime="2027-09-01">Dès le 1er septembre 2027</time>',
                '<strong>envoyer</strong>', 'Un PDF par e-mail ne suffit plus', 'Avec Prokejem, Julien facture',
            ], false);
            $page->assertSee('En attendant l’activation')->assertDontSee('Préparer mon envoi')
                ->assertSee('sans compte Prokejem')->assertSee('données obligatoires')
                ->assertSee('Voir pas à pas')->assertSee('Étape 4 sur 4')->assertSee('impayée')
                ->assertSee('css/invoice-journey.css')->assertSee('js/invoice-journey.js');
            $this->assertSame(1, substr_count($page->getContent(), 'id="parcours-facture"'));
        }
        $guide->assertSee('href="#cas-particuliers"', false)->assertSee('id="cas-particuliers"', false);
        $this->assertMatchesRegularExpression(
            '~href="'.preg_quote(route('tools.e-invoicing'), '~').'#cas-particuliers"\s+target="_blank"~',
            $editor->getContent()
        );
        $this->get(route('tools.create-quote'))->assertOk()->assertDontSee('id="parcours-facture"', false);
        config(['einvoicing.partner.send' => true]);
        $this->get(route('tools.e-invoicing'))->assertSee('Vérifier mon accès')->assertDontSee('Préparer mon envoi');
        $this->assertDatabaseCount('electronic_documents', 0);
    }

    public function test_the_electronic_invoice_guide_explains_the_same_bill_and_four_situations_without_sign_in(): void
    {
        $page = $this->get(route('tools.e-invoicing'))->assertOk()
            ->assertSeeInOrder(['Vue du client', 'Vue du logiciel', '100,00 €', '20,00 €', '120,00 €', '100.00', '20.00', '120.00'])
            ->assertSee('e-reporting')->assertSee('franchise en base')->assertSee('Factur-X')
            ->assertSee('exemples fictifs')->assertSee('votre plateforme agréée')
            ->assertDontSee('href="'.route('pro.einvoices.index', ['tab' => 'demo']).'"', false)
            ->assertSee('href="'.route('tools.create-invoice').'"', false)
            ->assertSee('https://www.impots.gouv.fr/je-consulte-la-liste-des-plateformes-agreees')
            ->assertSee('js/electronic-guide.js')->assertSee('css/electronic-guide.css');

        $html = $page->getContent();
        foreach (['entreprise', 'particulier', 'reception', 'franchise'] as $scenario) {
            $page->assertSee('aria-controls="exemple-'.$scenario.'"', false)
                ->assertSee('class="fe-story card" id="exemple-'.$scenario.'">', false);
        }
        $this->assertSame(12, substr_count($html, 'class="fe-scene"'));
        $this->assertSame(4, substr_count($html, '<input type="checkbox">'));
    }

    public function test_the_french_invoice_plan_is_accessible_without_an_account_or_javascript(): void
    {
        $plan = route('tools.e-invoicing').'#calendrier';
        $this->get(route('tools.index'))->assertOk()
            ->assertSee('class="hub-invoicing" href="'.$plan.'"', false);
        $guide = $this->get(route('tools.e-invoicing'))->assertOk()
            ->assertSeeInOrder([
                'id="parcours-facture"', 'href="#calendrier"', 'id="calendrier"', 'class="fe-picker" hidden',
                'id="fe-company"', 'id="fe-client"', 'Vos achats', 'Vos ventes', 'Chorus Pro',
                'href="'.route('tools.micro-invoice').'"', 'href="'.route('tools.create-invoice').'"',
                '<details class="fe-schedule" open>', '2026-09-01', '2027-09-01', 'Vérifier le calendrier officiel',
                'id="exemples"',
            ], false);
        foreach (['micro', 'pme', 'eti', 'entreprise', 'particulier', 'mixte', 'etranger', 'public'] as $value) {
            $guide->assertSee('<option value="'.$value.'">', false);
        }
        foreach (['micro-invoice', 'no-vat-invoice', 'deposit-invoice', 'quote-to-invoice'] as $tool) {
            $this->get(route('tools.'.$tool))->assertOk()
                ->assertSee('href="'.$plan.'" target="_blank" rel="noopener"', false);
        }
        $this->get(route('quote-tool.landing'))->assertOk()->assertSee('href="'.$plan.'"', false);
        $this->get(route('tools.create-quote'))->assertOk()->assertDontSee('href="'.$plan.'"', false);
        $this->assertDatabaseCount('electronic_documents', 0);
    }

    public function test_tools_are_discoverable_from_public_navigation_and_sitemap(): void
    {
        $hub = route('tools.index');
        $converter = route('tools.pdf-converter');
        $home = $this->get('/')->assertOk()->getContent();
        $this->assertGreaterThanOrEqual(3, substr_count($home, 'href="'.$hub.'"'));
        foreach (['pdf-form', 'pdf-editor', 'photo-editor', 'convert', 'compress', 'create-invoice', 'create-quote', 'e-invoicing'] as $entry) {
            $this->assertStringContainsString('href="'.route('tools.'.$entry).'"', $home);
        }
        $this->get($hub)->assertOk()->assertSee('Documents et PDF')
            ->assertSee('Outils professionnels')->assertSee('Travaux et services')
            ->assertSeeInOrder([route('tools.pdf-editor'), $converter], false)->assertSee(route('quote-tool.landing'), false)
            ->assertSee(route('demand.create'), false);
        $this->get('/sitemap.xml')->assertOk()->assertSee($hub.'</loc>', false)
            ->assertSee(route('tools.pdf-editor').'</loc>', false)->assertSee($converter.'</loc>', false);
    }

    public function test_catalogue_shows_real_examples_before_the_creation_links_without_trial_promotions(): void
    {
        $this->withoutVite();
        $hub = $this->get(route('tools.index'))->assertOk()
            ->assertDontSee('Premier PDF offert')->assertDontSee('7 jours')
            ->assertDontSee('Premier devis et première facture')->assertDontSee('sans carte')
            ->assertSee('id="model-dialog"', false)->assertSee('Consulter le guide');
        $this->assertSame(2, substr_count($hub->getContent(), 'class="model-preview"'));
        foreach (ToolCatalog::items('create') as $key => $meta) {
            $path = 'images/outils/modele-'.$meta['model'];
            $hub->assertSeeInOrder(['href="'.asset($path.'.png').'"', 'src="'.asset($path.'-400.png').'"',
                'class="tool-card template-action" href="'.route('tools.'.$key).'"', $meta['name']], false);
            $this->assertSame([400, 566], array_slice(getimagesize(public_path($path.'-400.png')), 0, 2));
            $this->assertSame([960, 1358], array_slice(getimagesize(public_path($path.'.png')), 0, 2));
        }
    }

    public function test_priority_tools_are_linked_directly_and_describe_their_actual_content(): void
    {
        $this->withoutVite();
        $home = $this->get(route('tools.index'))->assertOk()->getContent();
        $this->assertSame(1, preg_match('~<nav class="tool-shortcuts".*?</nav>~s', $home, $shortcuts));
        foreach (['all', 'pdf', 'photos', 'convert', 'compress', 'pro'] as $category) {
            $this->assertStringContainsString('data-category="'.$category.'"', $home);
        }
        foreach (ToolCatalog::PAGES as $key => $meta) {
            if ($key !== 'index' && ($meta['group'] ?? '') !== 'business') {
                $this->assertSame(1, substr_count($shortcuts[0], 'href="'.route('tools.'.$key).'"'), $key);
            }
        }
        foreach (['scanner', 'pdf-editor', 'photo-editor', 'convert', 'compress'] as $key) {
            $url = route('tools.'.$key);
            $this->assertStringContainsString('href="'.$url.'"', $shortcuts[0]);
            $this->assertNotEmpty(ToolCatalog::PAGES[$key]['updated']);
        }
        foreach (['compress', 'pdf-compressor', 'image-compressor'] as $key) {
            $this->get(route('tools.'.$key))->assertOk()->assertSee('id="size-limit"', false)
                ->assertSee('id="size-kb"', false)->assertSee('500 Ko')->assertSee('2 Mo')
                ->assertSee('id="cancel-size"', false)->assertSee('id="size-outcome"', false);
        }
        foreach (['compress', 'pdf-compressor', 'convert', 'photo-editor'] as $key) {
            $body = $this->get(route('tools.'.$key))->assertOk()->getContent();
            $this->assertStringContainsString('href="'.route('tools.pdf-editor').'"', explode('<main ', $body, 2)[1]);
        }
    }

    public function test_form_filler_is_public_local_and_separate_from_the_scan_editor(): void
    {
        $this->withoutVite();
        $url = route('tools.pdf-form');
        $this->assertSame(url('/outils/remplir-formulaire-pdf'), $url);
        $this->get(route('tools.pdf-editor'))->assertOk()->assertSee($url, false);
        $page = $this->get($url)->assertOk()->assertSee('Remplir un formulaire')
            ->assertSee('id="document-file"', false)->assertSee('application/pdf,image/jpeg,image/png', false)
            ->assertSee('id="sample"', false)->assertSee('id="download"', false)
            ->assertSee('id="signature-pad"', false)->assertSee('id="guides"', false)
            ->assertSee('id="pf-replace"', false)->assertSee('id="pf-close"', false)
            ->assertSee('id="pf-overview"', false)->assertSee('id="pf-numbers"', false)
            ->assertSee('id="pf-stack"', false)->assertSee('id="pf-toggle-side"', false)
            ->assertSee('aria-controls="pf-side"', false)->assertSee('id="pf-side"', false)
            ->assertSee('id="pf-auto"', false)->assertSee('id="pf-draft-list"', false)
            ->assertSee('id="pf-save-status"', false)->assertSee('id="pf-pause"', false)
            ->assertSee('Sauvegarde automatique sans compte')
            ->assertSee('id="pf-toggle-pages"', false)->assertSee('id="pf-inline-free"', false)
            ->assertSee('id="pf-inline-bold"', false)->assertSee('id="pf-inline-italic"', false)
            ->assertSee('id="pf-free"', false)->assertSee('id="pf-original"', false)
            ->assertSee('id="pf-bold"', false)->assertSee('id="pf-italic"', false)
            ->assertSee('Couleur du texte')->assertSee('data-place="select"', false)
            ->assertSee('id="pf-editor"', false)->assertSee('id="pf-new-photo"', false)
            ->assertSee('Aucun envoi au serveur')->assertDontSee('multipart/form-data')->assertDontSee('type="submit"', false);
        $this->assertStringContainsString("connect-src 'self'", $page->headers->get('Content-Security-Policy'));
        $this->post($url)->assertStatus(405);
    }

    public function test_pdf_editor_is_local_with_a_separate_word_export_path(): void
    {
        $this->withoutVite();
        $url = route('tools.pdf-editor');
        $response = $this->get($url)->assertOk()->assertSee('Ouvrir mon PDF')
            ->assertSee('pdf-edit-workspace.css')->assertSee('class="pf-hero card"', false)
            ->assertSee('id="pf-replace"', false)->assertSee('id="pf-toggle-side"', false)
            ->assertSee('id="pf-review"', false)->assertSee('id="pf-side"', false)
            ->assertSee('id="pf-page"', false)->assertSee('id="pf-numbers"', false)
            ->assertSee('id="pf-stack"', false)->assertSee('id="pf-overview-dialog"', false)
            ->assertSee('id="pf-save-status"', false)->assertSee('id="pf-sync"', false)
            ->assertSee('id="pf-auto"', false)->assertSee('id="pf-pause"', false)
            ->assertSee('data-api="/outils/modifier-pdf/brouillons"', false)
            ->assertSee('continue=pdf-editor', false)->assertDontSee('data-api="/outils/formulaires/brouillons"', false)
            ->assertSee('accept=".pdf,application/pdf"', false)->assertDontSee('id="photo-format"', false)
            ->assertDontSee('id="annotation-tools"', false)->assertDontSee('id="photo-ink"', false)->assertDontSee('photo-editor.css')
            ->assertDontSee('id="font-file"', false)->assertDontSee('id="original-letters"', false)
            ->assertDontSee('id="layer-tools"', false)->assertDontSee('id="cutout-auto"', false)
            ->assertDontSee('id="photo-blank"', false)->assertDontSee('id="template-grid"', false)
            ->assertSee(route('tools.photo-editor'), false)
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

    public function test_photo_editor_has_dedicated_input_and_output_options(): void
    {
        $this->withoutVite();
        $this->get('/outils/modifier-photo')->assertOk()->assertSee('Ouvrir ma photo')
            ->assertDontSee('pdf-edit-workspace.css')->assertDontSee('id="pf-overview-dialog"', false)
            ->assertSee('accept=".jpg,.jpeg,.png,image/jpeg,image/png"', false)
            ->assertSee('La copie PDF conserve les proportions')->assertSee('id="photo-format"', false)
            ->assertSee('photo-editor.css')->assertSee('data-studio-mode="draw"', false)
            ->assertSee('id="original-letters"', false)->assertSee('id="font-import"', false)
            ->assertSee('accept=".ttf,.otf,.woff,.woff2"', false)
            ->assertSee('data-brush="picker"', false)->assertSee('id="photo-resize"', false)
            ->assertSee('id="photo-hd"', false)->assertSee('id="layer-search"', false)
            ->assertSee('id="font-spacing"', false)->assertSee('id="art-nudge"', false)
            ->assertSee('id="tone-sharp"', false)->assertSee('data-look="night"', false)
            ->assertSee('id="annotation-tools"', false)->assertSee('id="art-inline"', false)
            ->assertSee('data-annotation="lens"', false)->assertSee('id="art-variants"', false)
            ->assertSee('id="band-remove"', false)->assertSee('id="rim-add"', false)
            ->assertSee('id="photo-copy"', false)->assertSee('value="webp"', false)
            ->assertSee('id="photo-apply-crop"', false)->assertSee('id="photo-ink"', false)
            ->assertSee('id="cutout-auto"', false)->assertSee('data-effect="repair"', false)
            ->assertSee('data-effect="blur"', false)->assertSee('data-effect="mosaic"', false)
            ->assertSee('id="tone-saturation"', false)->assertSee('id="layer-tools"', false)
            ->assertSee('id="blank-transparent"', false)->assertSee('id="photo-blank"', false)
            ->assertSeeInOrder(['data-social="square"', 'data-social="portrait"', 'data-social="story"', 'data-social="wide"'], false)
            ->assertSeeInOrder(['value="jpg"', 'value="png"', 'value="pdf"'], false)
            ->assertDontSee('exemple-scan.pdf')->assertSee('id="inline-text"', false);
    }

    public function test_pdf_compression_offers_quality_settings_and_keeps_image_only_export_opt_in(): void
    {
        $this->withoutVite();
        foreach (['/outils/compresser-fichier', '/outils/compresser-pdf'] as $url) {
            $this->get($url)->assertOk()
                ->assertSee('Qualité d’origine')->assertSee('Légère')->assertSee('Équilibrée')->assertSee('Forte')
                ->assertSee('id="image-quality" type="range"', false)
                ->assertSee('id="view-original"', false)->assertSee('id="view-copy"', false)
                ->assertSee('id="preview-page"', false)->assertSee('id="expand-preview"', false)
                ->assertSee('Texte et liens conservés')
                ->assertSee('<input type="checkbox" id="rasterize">', false)
                ->assertSee('Pour un PDF signé, conservez l’original')
                ->assertDontSee('Les pages deviennent des images fixes')
                ->assertDontSee('id="flatten-warning"', false);
        }
    }

    public function test_word_pages_can_be_converted_to_images_in_the_browser_only(): void
    {
        $this->withoutVite();
        $url = route('tools.word-image');
        $this->assertSame(url('/outils/word-en-image'), $url);
        $page = $this->get($url)->assertOk()->assertSee('Choisir un fichier Word')
            ->assertSee('accept=".docx,.doc,', false)->assertSee('value="png"', false)
            ->assertSee('value="jpg"', false)->assertSee('Haute définition')
            ->assertSee('id="word-preview"', false)->assertSee('id="page-number"', false)
            ->assertSee('Télécharger le ZIP')->assertSee('Aucun envoi au serveur')
            ->assertDontSee('multipart/form-data')->assertDontSee('type="submit"', false);
        $this->assertStringContainsString("connect-src 'self'", $page->headers->get('Content-Security-Policy'));
        $this->get('/outils/pdf-en-word')->assertOk()->assertSee('href="'.$url.'"', false);
        $this->post($url)->assertStatus(405);
    }

    public function test_public_tools_have_distinct_crawlable_pages_and_local_processing(): void
    {
        $this->withoutVite();
        $sitemap = $this->get('/sitemap.xml')->assertOk()->getContent();
        $hub = $this->get('/outils')->assertOk();
        $conversion = $this->get('/outils/convertir-fichier')->assertOk();
        $this->assertCount(22, ToolCatalog::items());
        $titles = $descriptions = [];
        foreach (ToolCatalog::PAGES as $key => $meta) {
            $url = route('tools.'.$key);
            $this->assertSame(url($meta['path']), $url);
            $this->assertSame(1, substr_count($sitemap, '<loc>'.$url.'</loc>'));
            if (isset($meta['updated'])) {
                $this->assertStringContainsString('<loc>'.$url.'</loc><lastmod>'.$meta['updated'].'</lastmod>', $sitemap);
            }
            $hub->assertSee('href="'.$url.'"', false);
            if (($meta['group'] ?? '') === 'convert') {
                $conversion->assertSee('href="'.$url.'"', false);
            }
            $page = $this->get($url.'?utm_source=tests')->assertOk()->assertHeaderMissing('X-Robots-Tag')
                ->assertSee('<title>'.e($meta['title']).'</title>', false)
                ->assertSee('name="description" content="'.e($meta['description']).'"', false)
                ->assertSee('rel="canonical" href="'.$url.'"', false)
                ->assertSee('content="index,follow,max-image-preview:large"', false)
                ->assertDontSee('noindex')->assertDontSee('multipart/form-data');
            $titles[] = $meta['title'];
            $descriptions[] = $meta['description'];
            $commercial = isset($meta['kind']);
            $this->assertStringContainsString($commercial ? "form-action 'self'" : "form-action 'none'", $page->headers->get('Content-Security-Policy'));
            $this->assertSame(1, substr_count($page->getContent(), '<h1>'));
            $this->assertSame(1, preg_match('~<script type="application/ld\+json">(.*?)</script>~s', $page->getContent(), $match));
            [$crumbs, $content] = json_decode($match[1], true, flags: JSON_THROW_ON_ERROR)['@graph'];
            $this->assertSame('BreadcrumbList', $crumbs['@type']);
            $this->assertSame($url, collect($crumbs['itemListElement'])->last()['item']);
            $this->assertSame($url, $content['url']);
            if (in_array($key, ['index','convert'], true)) {
                $this->assertSame('CollectionPage', $content['@type']);
                $this->assertCount($key === 'index' ? 22 : 5, $content['mainEntity']['itemListElement']);
            } elseif ($key === 'mayotte-invoicing') {
                $this->assertSame('Article', $content['@type']);
                $page->assertSee('<h1>Facturation électronique à Mayotte</h1>', false)
                    ->assertSee('territoire=mayotte')->assertSee('e-reporting')->assertDontSee('id="document-file"', false);
            } elseif ($key === 'vat-calculator') {
                $this->assertSame('WebApplication', $content['@type']);
                $page->assertSee('id="vat-amount"', false)->assertSee('id="vat-rate"', false)
                    ->assertSee('id="vat-gross"', false)->assertDontSee('id="document-file"', false);
            } elseif ($key === 'e-invoicing') {
                $this->assertSame('Article', $content['@type']);
                $this->assertSame($meta['name'], $content['headline']);
                $page->assertSee('<h1>Facturation électronique</h1>', false)
                    ->assertSee('1er septembre 2026')->assertSee('1er septembre 2027')->assertSee('Mayotte')
                    ->assertSee('Un PDF ordinaire envoyé par e-mail ne suffit pas')
                    ->assertSee('href="'.route('tools.create-invoice').'"', false)
                    ->assertSee('href="'.route('tools.create-quote').'"', false)
                    ->assertDontSee('id="document-file"', false);
            } else {
                $this->assertSame('WebApplication', $content['@type']);
                if ($commercial) {
                    $this->assertSame('BusinessApplication', $content['applicationCategory']);
                    $this->assertArrayNotHasKey('offers', $content);
                    $page->assertDontSee('Premier PDF')->assertDontSee('Première facture offerte')->assertDontSee('Premier devis offert');
                    $this->assertSame(asset('images/outils/modele-'.$meta['model'].'.png'), $content['image']);
                    $page->assertSee('<h1>'.$meta['name'].'</h1>', false)
                        ->assertSeeInOrder(['id="commercial-form"', $meta['group'] === 'business' ? 'id="biz-title"' : 'id="generator-help"'], false);
                }
                $this->assertTrue($content['isAccessibleForFree']);
                $page->assertSee($commercial ? 'id="commercial-form"' : 'id="document-file"', false);
            }
            $this->post($url)->assertStatus(405);
        }
        $this->assertSame($titles, array_unique($titles));
        $this->assertSame($descriptions, array_unique($descriptions));
        $this->get('/tools/image-compressor')->assertStatus(301)->assertRedirect(route('tools.image-compressor'));
        $this->post('/tools/image-compressor')->assertStatus(405);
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
        $this->get('/outils/modifier-photo')->assertOk()->assertSee('Mon espace');
        $this->get('/outils/compresser-fichier')->assertOk()->assertSee('Mon espace');
    }
}
