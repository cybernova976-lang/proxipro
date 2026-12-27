<?php

namespace App\Http\Controllers;

use App\Models\Ad;
use App\Models\User;
use App\Services\ServicePageDirectory;
use App\Support\MarketplaceGuideCatalog;
use App\Support\ServicePageCatalog;
use App\Support\ToolCatalog;
use Illuminate\Http\Response;

class SeoController extends Controller
{
    public function sitemap(): Response
    {
        $urls = collect([
            ['loc' => route('homepage'), 'lastmod' => '2026-12-27', 'priority' => '1.0'],
            ['loc' => route('providers.index'), 'lastmod' => '2026-12-27', 'priority' => '0.8'],
            ['loc' => route('about'), 'lastmod' => '2026-12-27', 'priority' => '0.8'],
            ['loc' => route('press'), 'lastmod' => '2026-12-27', 'priority' => '0.5'],
            ['loc' => route('ads.index'), 'lastmod' => '2026-12-27', 'priority' => '0.9'],
            ['loc' => route('demand.create'), 'lastmod' => null, 'priority' => '0.8'],
            ['loc' => route('contact.index'), 'lastmod' => null, 'priority' => '0.5'],
            ['loc' => route('guides.index'), 'lastmod' => null, 'priority' => '0.7'],
            ['loc' => route('public.provider-offers'), 'lastmod' => null, 'priority' => '0.6'],
            ['loc' => route('legal.terms'), 'lastmod' => null, 'priority' => '0.3'],
            ['loc' => route('legal.privacy'), 'lastmod' => null, 'priority' => '0.3'],
            ['loc' => route('legal.mentions'), 'lastmod' => null, 'priority' => '0.3'],
        ]);

        foreach (ToolCatalog::PAGES as $tool => $page) {
            $urls->push(['loc' => route('tools.'.$tool), 'lastmod' => $page['updated'] ?? null, 'priority' => '0.8']);
        }

        MarketplaceGuideCatalog::all()->each(fn (array $guide) => $urls->push([
            'loc' => route('guides.show', $guide['slug']),
            'lastmod' => null,
            'priority' => '0.6',
        ]));

        // Pages « Services » : l'accueil et les catégories toujours ; un métier ou
        // une ville seulement si un prestataire ou une offre y figure.
        $urls->push(['loc' => route('services.index'), 'lastmod' => '2026-12-27', 'priority' => '0.8']);
        $serviceCategories = ServicePageCatalog::categories();
        foreach ($serviceCategories as $category) {
            $urls->push(['loc' => route('services.category', $category['slug']), 'lastmod' => '2026-12-27', 'priority' => '0.7']);
        }

        // Les comptes internes ou de test (config feed.hidden_author_ids) ne sont
        // pas soumis aux moteurs de recherche : ni leurs annonces, ni leur profil.
        $hiddenAuthorIds = Ad::hiddenAuthorIds();

        try {
            $supply = app(ServicePageDirectory::class)->supply();
            foreach ($serviceCategories as $category) {
                foreach ($category['trades'] as $trade) {
                    if (! isset($supply[$trade['name']])) {
                        continue;
                    }
                    $urls->push(['loc' => route('services.trade', [$category['slug'], $trade['slug']]), 'lastmod' => null, 'priority' => '0.7']);
                    foreach (array_keys($supply[$trade['name']]) as $citySlug) {
                        $urls->push(['loc' => route('services.city', [$category['slug'], $trade['slug'], $citySlug]), 'lastmod' => null, 'priority' => '0.6']);
                    }
                }
            }

            Ad::marketplaceActive()
                ->excludingHiddenAuthors()
                ->where('visibility', 'public')
                ->whereHas('user', fn ($query) => $query->where('is_active', true))
                ->select(['id', 'updated_at'])
                ->latest('updated_at')
                ->limit(20000)
                ->each(fn (Ad $ad) => $urls->push([
                    'loc' => route('ads.show', $ad),
                    'lastmod' => $ad->updated_at?->toAtomString(),
                    'priority' => '0.7',
                ]));

            User::withoutInvisibleAdmins()
                ->where('is_active', true)
                ->where('profile_public', true)
                ->where(fn ($query) => $query
                    ->where('user_type', 'professionnel')
                    ->orWhere('is_service_provider', true))
                // Un profil sans métier, sans compétence et sans présentation n'a rien à montrer.
                ->withIndexableProfile()
                ->when($hiddenAuthorIds !== [], fn ($query) => $query->whereNotIn('id', $hiddenAuthorIds))
                ->select(['id', 'updated_at'])
                ->latest('updated_at')
                ->limit(20000)
                ->each(fn (User $user) => $urls->push([
                    'loc' => route('profile.public', $user->id),
                    'lastmod' => $user->updated_at?->toAtomString(),
                    'priority' => '0.6',
                ]));
        } catch (\Throwable $exception) {
            report($exception);

            // Une panne temporaire ne doit pas faire disparaître les profils et les offres du plan.
            return response('Plan du site temporairement indisponible.', 503,
                ['Retry-After' => '600', 'Cache-Control' => 'no-store']);
        }

        $escape = static fn (string $value): string => htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $body = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
        $body .= "<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n";

        foreach ($urls->keyBy('loc') as $url) {
            $body .= "  <url><loc>{$escape($url['loc'])}</loc>";
            if ($url['lastmod']) {
                $body .= "<lastmod>{$escape($url['lastmod'])}</lastmod>";
            }
            $body .= "<priority>{$url['priority']}</priority></url>\n";
        }

        $body .= '</urlset>';

        return response($body, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }
}
