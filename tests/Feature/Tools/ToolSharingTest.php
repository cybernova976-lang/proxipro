<?php

namespace Tests\Feature\Tools;

use App\Support\ToolCatalog;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ToolSharingTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_public_tool_has_its_own_message_image_and_clean_link(): void
    {
        $pages = ToolCatalog::SHARE_PAGES;
        $messages = array_column($pages, 'share');
        $this->assertCount(count($pages), array_unique($messages));
        $this->assertCount(count($pages), array_unique(array_column($pages, 'card_title')));
        $this->assertCount(count($pages), array_unique(array_column($pages, 'share_title')));
        $this->assertCount(count($pages), array_unique(array_column($pages, 'share_preview')));
        $urls = array_map(fn ($key) => ToolCatalog::shareUrl($key), array_keys($pages));

        foreach ($pages as $key => $entry) {
            $url = $key === 'landing' ? route('quote-tool.landing') : url($entry['path']);
            $image = 'images/outils/partage/'.$key.'.jpg';
            $imageUrl = asset($image).'?v='.hash_file('crc32b', public_path($image));
            $this->assertSame([1200, 630, IMAGETYPE_JPEG], array_slice(getimagesize(public_path($image)), 0, 3));
            $this->assertNotEmpty($entry['share']);
            $this->assertNotEmpty($entry['share_preview']);
            $this->assertNotSame($entry['share_preview'], $entry['share'], $key);
            $this->assertDoesNotMatchRegularExpression(
                '/facture?[ -]?x|prokejem pro\b|partenariat/iu',
                implode(' ', [$entry['card_title'], ...($entry['card_lines'] ?? []), $entry['card_benefit'] ?? '', $entry['share_title'], $entry['share_preview'], $entry['share']]),
                $key
            );
            $response = $this->get($url.'?utm_source=tracking&token=private-test')->assertOk()
                ->assertSee('property="og:url" content="'.$url.'"', false)
                ->assertSee('property="og:title" content="'.e($entry['share_title']).'"', false)
                ->assertSee('name="twitter:title" content="'.e($entry['share_title']).'"', false)
                ->assertSee('property="og:description" content="'.e($entry['share_preview']).'"', false)
                ->assertSee('name="twitter:description" content="'.e($entry['share_preview']).'"', false)
                ->assertSee('property="og:image" content="'.$imageUrl.'"', false)
                ->assertSee('name="twitter:image" content="'.$imageUrl.'"', false)
                ->assertSee('js/tool-share.js')->assertSee('css/tool-share.css');
            $this->assertStringContainsString('property="og:image" content="'.$imageUrl.'"', substr($response->getContent(), 0, 2048), $key);

            $dom = new DOMDocument;
            $dom->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
            $xpath = new DOMXPath($dom);
            $this->assertSame(1, $xpath->query('//*[@aria-controls="tool-share"]')->length);
            $this->assertSame(1, $xpath->query('//meta[@property="og:title"]')->length);
            $options = '//dialog[@id="tool-share"]//select/descendant::option';
            $selected = $xpath->query($options.'[@selected]');
            $this->assertSame(1, $selected->length, $key);
            $this->assertSame($url, $selected->item(0)->getAttribute('value'));
            $this->assertSame($entry['share'], $selected->item(0)->getAttribute('data-message'));
            $this->assertSame($entry['share_preview'], $selected->item(0)->getAttribute('data-preview'));
            $this->assertSame($entry['share_title'], $selected->item(0)->getAttribute('data-share-title'));
            $this->assertSame(ToolCatalog::shareImage($key), $selected->item(0)->getAttribute('data-image'));

            $links = [];
            foreach ($xpath->query($options) as $option) {
                $links[] = $option->getAttribute('value');
            }
            $this->assertEqualsCanonicalizing($urls, $links);

            if ($key !== 'index') {
                $this->assertLessThanOrEqual(45, mb_strlen($entry['share_title']), $key);
                $this->assertLessThanOrEqual(55, mb_strlen($entry['share_preview']), $key);
                $this->assertLessThanOrEqual($key === 'pdf-form' ? 140 : 115, mb_strlen($entry['share']), $key);
                $this->assertNotSame($entry['card_title'], $entry['share_title']);
                $this->assertSame($entry['card_title'], $selected->item(0)->textContent);
                $this->assertStringNotContainsString('?', $entry['share']);

                $nav = '//nav[@class="other-tools"]';
                $this->assertSame(1, $xpath->query($nav.'/details/summary')->length);
                $quick = $xpath->query($nav.'/div/a');
                $this->assertSame(4, $quick->length, $key);
                $otherUrls = array_diff($urls, [
                    ToolCatalog::shareUrl('index'), ToolCatalog::shareUrl('mayotte-invoicing'), $url,
                ]);
                foreach ($quick as $a) {
                    $this->assertContains($a->getAttribute('href'), $otherUrls);
                }
                $directory = [];
                foreach ($xpath->query($nav.'/details//a') as $a) {
                    $directory[] = $a->getAttribute('href');
                }
                $this->assertEqualsCanonicalizing($otherUrls, $directory, $key);
            }
        }
    }

    public function test_scanner_share_shows_the_two_sides_on_one_page(): void
    {
        $scanner = ToolCatalog::SHARE_PAGES['scanner'];
        $this->assertSame('2 photos, 1 seule page', implode(' ', $scanner['card_lines']));
        $this->assertStringContainsString('scanner magique', $scanner['share']);
        $this->assertStringContainsString('sur une seule page PDF', $scanner['share']);
        $this->get(route('tools.scanner').'?via=whatsapp&apercu=104883bf')->assertOk()
            ->assertSee('property="og:title" content="Recto et verso sur une seule page"', false)
            ->assertSee('property="og:description" content="On dirait un vrai scan… avec seulement deux photos !"', false)
            ->assertSee('property="og:image:alt" content="'.$scanner['card_alt'].' | Prokejem Outils"', false)
            ->assertSee('name="twitter:image:alt" content="'.$scanner['card_alt'].' | Prokejem Outils"', false)
            ->assertSee('property="og:image" content="'.ToolCatalog::shareImage('scanner').'"', false)
            ->assertDontSee('Bords redressés, ombres atténuées');
    }

    public function test_form_promotes_both_pdf_tools_without_sharing_the_current_document_url(): void
    {
        $form = route('tools.pdf-form');
        $editor = route('tools.pdf-editor');
        $page = ToolCatalog::SHARE_PAGES['pdf-form'];
        $caption = 'Essayez ces outils pour remplir vos formulaires ou modifier des fichiers PDF';
        $this->assertSame($caption, implode(' ', $page['card_lines']));
        $this->assertSame('Remplissez un formulaire PDF et modifiez vos PDF scannés en préservant la qualité visuelle et la mise en page grâce à la technologie OCR.', $page['share']);
        $response = $this->get($form.'?apercu=af9063e3&token=private-test')->assertOk()
            ->assertSee('rel="canonical" href="'.$form.'"', false)
            ->assertSee('property="og:image:alt" content="'.$caption.' | Prokejem Outils"', false)
            ->assertSee('name="twitter:image:alt" content="'.$caption.' | Prokejem Outils"', false)
            ->assertSee('property="og:description" content="L’OCR reconnaît le texte de vos documents scannés."', false)
            ->assertSeeInOrder(['class="other-tools__quick"', 'href="'.$editor.'"', 'class="other-tools__pdf"', 'Modifier un PDF scanné', 'id="browse"'], false);
        $this->assertDoesNotMatchRegularExpression('/sans\s+imprimer|écrivez sur les pointillés/iu', $response->getContent());
        $this->assertStringNotContainsString('http', $page['share']);
        $this->get($editor)->assertOk()
            ->assertSeeInOrder(['class="other-tools__quick"', 'href="'.$form.'"', 'class="other-tools__pdf"', 'Remplir un formulaire PDF', 'id="browse"'], false);
    }

    public function test_collection_card_and_message_describe_complementary_uses(): void
    {
        $page = ToolCatalog::SHARE_PAGES['index'];
        $caption = 'Essayez l’outil intuitif de création de devis et facture + outil d’édition PDF';
        $this->assertSame($caption, $page['card_title'].' '.$page['card_benefit']);
        $this->assertStringContainsString('Après activation, envoyez et recevez vos factures électroniques', $page['share_preview']);
        $this->assertStringContainsString('via SUPER PDP, plateforme agréée par l’État', $page['share_preview']);
        $this->assertMatchesRegularExpression('/devis.*facture.*PDF.*téléphone.*ordinateur/u', $page['share']);
        $this->get(route('tools.index').'?apercu=12345678')->assertOk()
            ->assertSee('rel="canonical" href="'.route('tools.index').'"', false)
            ->assertSee('property="og:url" content="'.route('tools.index').'"', false)
            ->assertSee('rel="image_src" href="'.ToolCatalog::shareImage('index').'"', false)
            ->assertSee('property="og:image:alt" content="'.$caption.' | Prokejem Outils"', false)
            ->assertSee('name="twitter:image:alt" content="'.$caption.' | Prokejem Outils"', false);
    }
}
