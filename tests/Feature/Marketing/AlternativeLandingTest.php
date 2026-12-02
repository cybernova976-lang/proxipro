<?php

namespace Tests\Feature\Marketing;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pages d'arrivée des campagnes : une pour qui cherche un prestataire, une
 * pour qui cherche des clients.
 */
class AlternativeLandingTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_client_page_leads_to_the_demand_form_with_a_single_primary_button(): void
    {
        $html = $this->get(route('landing.alternative', ['utm_source' => 'google', 'utm_campaign' => 'alternative-particuliers']))
            ->assertOk()->getContent();
        $main = $this->main($html);

        $this->assertStringContainsString('<h1>Une autre façon de trouver un prestataire</h1>', $main);
        $this->assertSame(1, substr_count($main, 'class="pk-svc-btn"'));
        $this->assertMatchesRegularExpression('#class="pk-svc-btn" href="'.preg_quote(route('demand.create'), '#').'"#', $main);
        $this->assertStringContainsString('href="'.route('landing.alternative.providers').'"', $main);
        $this->assertStringContainsString('href="'.route('services.index').'"', $main);
        $this->assertSame(4, substr_count($main, 'pk-alt-points__icon'));
        $this->assertSame(4, substr_count($main, '<details>'));
        $this->assertStringContainsString('Comment ça marche', $main);
        $this->assertStringContainsString('Les services proposés', $main);

        // L'adresse de référence ne porte pas les marques de campagne.
        $this->assertStringContainsString('<link rel="canonical" href="'.route('landing.alternative').'">', $html);
        $this->assertStringContainsString('<title>Une alternative pour trouver un prestataire - Prokejem</title>', $html);
    }

    public function test_the_provider_page_leads_to_the_provider_signup(): void
    {
        $html = $this->get(route('landing.alternative.providers'))->assertOk()->getContent();
        $main = $this->main($html);

        $this->assertStringContainsString('<h1>Une autre plateforme pour trouver des clients</h1>', $main);
        $this->assertSame(1, substr_count($main, 'class="pk-svc-btn"'));
        $this->assertMatchesRegularExpression('#class="pk-svc-btn" href="'.preg_quote(e(route('register', ['continue' => 'provider'])), '#').'"#', $main);
        $this->assertStringContainsString('href="'.route('public.provider-offers').'"', $main);
        $this->assertStringContainsString('Créez votre profil', $main);
        $this->assertStringNotContainsString('Les services proposés', $main);
    }

    public function test_the_pages_name_no_competitor_and_show_no_figure(): void
    {
        foreach (['landing.alternative', 'landing.alternative.providers'] as $route) {
            $text = mb_strtolower(strip_tags($this->main($this->get(route($route))->assertOk()->getContent())));

            foreach (['allovoisins', 'yoojo', 'ring twice', 'ringtwice', 'starofservice', 'leboncoin', 'frizbiz', 'needhelp', 'taskrabbit', 'fiverr', 'malt'] as $name) {
                $this->assertStringNotContainsString($name, $text, "La page « {$route} » cite « {$name} ».");
            }
            // Aucun chiffre : ni prix, ni pourcentage, ni nombre de membres (les étapes sont numérotées 1, 2, 3).
            $this->assertSame(0, preg_match('/\d{2,}|\d\s*(%|€)/u', $text), "La page « {$route} » affiche un chiffre.");
        }
    }

    private function main(string $html): string
    {
        $from = strpos($html, '<main class="pk-svc pk-alt"');
        $this->assertNotFalse($from, 'Page d’arrivée introuvable.');

        return substr($html, $from, strpos($html, '</main>', $from) - $from);
    }
}
