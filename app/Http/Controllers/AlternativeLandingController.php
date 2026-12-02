<?php

namespace App\Http\Controllers;

use App\Support\ServicePageCatalog;

/**
 * Pages d'arrivée des campagnes de publicité : l'une pour qui cherche un
 * prestataire, l'autre pour qui cherche des clients. Textes : config/landing_alternative.php.
 */
class AlternativeLandingController extends Controller
{
    public function client()
    {
        return $this->page('client');
    }

    public function provider()
    {
        return $this->page('provider');
    }

    private function page(string $audience)
    {
        $page = config('landing_alternative.'.$audience);

        return view('landing.alternative', [
            'audience' => $audience,
            'page' => $page,
            'ctaUrl' => route(...$page['cta']['route']),
            'steps' => $page['steps'] ?? config('service_pages.steps', []),
            'categories' => $page['showCategories'] ? ServicePageCatalog::categories() : [],
        ]);
    }
}
