<?php

namespace App\Support;

use App\Models\Ad;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Données structurées (schema.org) des pages publiques.
 *
 * Deux règles :
 *  - n'y mettre que ce que la page affiche déjà à un visiteur ;
 *  - aucun chiffre qui ne soit pas mesuré (pas de note sans avis, pas de prix
 *    quand l'annonce est « à négocier »).
 *
 * Une page qui n'est pas proposée aux moteurs de recherche ne reçoit rien.
 */
class SeoStructuredData
{
    private const SERVICE_DOMAINS = ['service', 'services'];

    public const SITE_TITLE = 'Prokejem – Trouver un prestataire ou proposer ses services';

    public const SITE_DESCRIPTION = 'Trouvez un prestataire près de chez vous ou proposez vos services partout en France. Avec Prokejem Outils, créez un devis, une facture ou modifiez un PDF.';

    public const IDENTITY = 'Prokejem est une plateforme française qui met en relation les personnes qui cherchent un service et les prestataires, particuliers ou professionnels, qui le proposent.';

    /** Keep the public links and the organization's sameAs references consistent. */
    public static function socialProfiles(): array
    {
        return array_filter(config('site.social', []), static function ($link, $network) {
            return is_string($link) && filter_var($link, FILTER_VALIDATE_URL)
                && parse_url($link, PHP_URL_SCHEME) === 'https'
                && in_array(parse_url($link, PHP_URL_HOST), [$network.'.com', 'www.'.$network.'.com'], true)
                && trim((string) parse_url($link, PHP_URL_PATH), '/') !== '';
        }, ARRAY_FILTER_USE_BOTH);
    }

    public static function forPlatform(bool $about = false): array
    {
        $home = rtrim(route('homepage'), '/').'/';
        $organization = ['@id' => $home.'#organisation'];
        $website = ['@id' => $home.'#site'];
        $siren = preg_replace('/\D/', '', (string) config('legal.registration_number'));
        $entity = $organization + [
            '@type' => 'Organization',
            'name' => 'Prokejem',
            'legalName' => config('legal.entity_name'),
            'description' => self::IDENTITY,
            'url' => $home,
            'logo' => asset('images/brand/prokejem-symbol-1024.png'),
            'areaServed' => ['@type' => 'Country', 'name' => 'France'],
            'contactPoint' => ['@type' => 'ContactPoint', 'contactType' => 'service client',
                'url' => route('contact.index'), 'availableLanguage' => 'fr'],
        ];
        $links = [];
        if (strlen($siren) === 9) {
            $entity['identifier'] = ['@type' => 'PropertyValue', 'propertyID' => 'SIREN', 'value' => $siren];
            $links[] = 'https://annuaire-entreprises.data.gouv.fr/entreprise/'.$siren;
        }
        $links = array_merge($links, array_values(self::socialProfiles()));
        if ($links) {
            $entity['sameAs'] = $links;
        }
        $site = $website + [
            '@type' => 'WebSite', 'name' => 'Prokejem', 'url' => $home, 'inLanguage' => 'fr',
            'publisher' => $organization, 'description' => self::SITE_DESCRIPTION,
        ];
        $page = [
            '@type' => $about ? 'AboutPage' : 'WebPage',
            '@id' => ($about ? route('about') : $home).'#page',
            'url' => $about ? route('about') : $home,
            'name' => $about ? 'Qui sommes-nous ? – Prokejem' : self::SITE_TITLE,
            'inLanguage' => 'fr', 'isPartOf' => $website, 'about' => $organization,
            'publisher' => $organization,
        ];
        if ($about) {
            $page['mainEntity'] = $organization;
        }

        return ['@context' => 'https://schema.org', '@graph' => [$entity, $site, $page]];
    }

    public static function forTool(string $tool, array $meta, array $items): array
    {
        $url = route('tools.'.$tool);
        $steps = [['Accueil', route('homepage')], ['Prokejem Outils', route('tools.index')]];
        if ($tool !== 'index') {
            $steps[] = [$meta['name'], $url];
        }
        $page = ['name' => $meta['name'], 'url' => $url, 'description' => $meta['description'], 'inLanguage' => 'fr',
            'publisher' => ['@type' => 'Organization', '@id' => rtrim(route('homepage'), '/').'/#organisation', 'name' => 'Prokejem', 'url' => route('homepage')]];
        if (isset($meta['updated'])) {
            $page['dateModified'] = $meta['updated'];
        }
        if (in_array($tool, ['e-invoicing', 'mayotte-invoicing'], true)) {
            $page += [
                '@type' => 'Article', 'headline' => $meta['name'],
                'author' => $page['publisher'],
                'mainEntityOfPage' => $url, 'isAccessibleForFree' => true,
            ];
        } elseif (in_array($tool, ['index', 'convert'], true)) {
            $list = [];
            foreach ($items as $id => $item) {
                $list[] = ['@type' => 'ListItem', 'position' => count($list) + 1,
                    'name' => $item['name'], 'url' => route('tools.'.$id)];
            }
            $page += ['@type' => 'CollectionPage', 'mainEntity' => ['@type' => 'ItemList', 'itemListElement' => $list]];
        } else {
            $page += ['@type' => 'WebApplication', 'applicationCategory' => 'UtilitiesApplication',
                'operatingSystem' => 'Web', 'isAccessibleForFree' => true];
            if (isset($meta['kind'])) {
                $page['applicationCategory'] = 'BusinessApplication';
                $page['image'] = asset('images/outils/modele-'.$meta['model'].'.png');
            }
        }

        return ['@context' => 'https://schema.org', '@graph' => [self::breadcrumb($steps), $page]];
    }

    /** Seuls les liens visibles qui mènent à des pages proposées aux moteurs. */
    public static function forServices(array $categories): array
    {
        $url = route('services.index');
        $list = [];
        foreach ($categories as $category) {
            $list[] = ['@type' => 'ListItem', 'position' => count($list) + 1,
                'name' => $category['name'], 'url' => route('services.category', $category['slug'])];
        }

        return ['@context' => 'https://schema.org', '@graph' => [
            self::breadcrumb([['Accueil', route('homepage')], ['Services', $url]]),
            ['@type' => 'CollectionPage', 'url' => $url, 'name' => 'Tous les services', 'inLanguage' => 'fr',
                'isPartOf' => ['@id' => rtrim(route('homepage'), '/').'/#site'],
                'mainEntity' => ['@type' => 'ItemList', 'itemListElement' => $list]],
        ]];
    }

    /**
     * Fiche d'une annonce : fil d'Ariane, et description du service pour une offre.
     */
    public static function forAd(Ad $ad, ?string $domain = null): ?array
    {
        if (! self::adIsIndexable($ad)) {
            return null;
        }

        $url = route('ads.show', $ad);
        $graph = [
            self::breadcrumb([
                ['Accueil', route('homepage')],
                ['Annonces', route('ads.index')],
                [(string) $ad->title, $url],
            ]),
        ];

        $domain = $domain ?: $ad->publication_domain;
        if ($ad->service_type === 'offre' && in_array($domain, self::SERVICE_DOMAINS, true)) {
            $graph[] = self::serviceNode($ad, $url);
        }

        return ['@context' => 'https://schema.org', '@graph' => $graph];
    }

    /**
     * Profil public d'un membre.
     */
    public static function forProfile(User $user): ?array
    {
        if (! $user->hasPublicProfile() || ! $user->is_active || ! $user->hasIndexableProfile()) {
            return null;
        }

        $url = route('profile.public', $user->id);
        $person = self::filled([
            '@type' => 'Person',
            'name' => (string) $user->name,
            'url' => $url,
            'jobTitle' => self::text($user->profession, 120),
            'description' => self::text($user->bio, 300),
            'image' => $user->avatar ? storage_url($user->avatar) : null,
            'address' => $user->city ? self::filled([
                '@type' => 'PostalAddress',
                'addressLocality' => self::text($user->city, 120),
                'addressCountry' => self::text($user->country, 80),
            ]) : null,
        ]);

        return [
            '@context' => 'https://schema.org',
            '@type' => 'ProfilePage',
            'url' => $url,
            'name' => 'Profil de '.$user->name,
            'dateCreated' => $user->created_at?->toAtomString(),
            'mainEntity' => $person,
        ];
    }

    /**
     * Fil d'Ariane d'une page publique : il doit reprendre celui que la page affiche.
     *
     * @param  list<array{0: string, 1: string}>  $steps  [libellé, adresse]
     */
    public static function forBreadcrumb(array $steps): ?array
    {
        if (count($steps) < 2) {
            return null;
        }

        return ['@context' => 'https://schema.org'] + self::breadcrumb($steps);
    }

    private static function adIsIndexable(Ad $ad): bool
    {
        return $ad->visibility === 'public'
            && $ad->status === 'active'
            && (bool) $ad->user?->is_active
            && ! $ad->user->isInvisibleAdmin()
            && (! $ad->expires_at || $ad->expires_at->isFuture());
    }

    private static function serviceNode(Ad $ad, string $url): array
    {
        $photo = collect($ad->photos ?? [])
            ->first(fn ($path) => is_string($path) && preg_match('/\.(jpe?g|png|webp)$/i', $path));
        $place = self::text($ad->city ?: $ad->location, 120);
        $owner = $ad->user;

        return self::filled([
            '@type' => 'Service',
            'name' => (string) $ad->title,
            'description' => self::text($ad->description ?: $ad->title, 300),
            'url' => $url,
            'serviceType' => self::text($ad->category, 120),
            'image' => $photo ? storage_url($photo) : null,
            'areaServed' => $place ? ['@type' => 'Place', 'name' => $place] : null,
            'provider' => $owner ? self::filled([
                '@type' => 'Person',
                'name' => (string) $owner->name,
                'url' => $owner->hasPublicProfile() ? route('profile.public', $owner->id) : null,
            ]) : null,
            'offers' => self::offerNode($ad, $url),
        ]);
    }

    /**
     * Le prix n'est transmis que s'il est affiché tel quel sur l'annonce :
     * prix fixe ou tarif horaire. « À négocier » ne donne aucun montant.
     */
    private static function offerNode(Ad $ad, string $url): ?array
    {
        $type = $ad->effective_price_type;
        if ($ad->price === null || ! in_array($type, ['fixed', 'hourly'], true) || (float) $ad->price <= 0) {
            return null;
        }

        $price = number_format((float) $ad->price, 2, '.', '');
        $offer = ['@type' => 'Offer', 'url' => $url, 'price' => $price, 'priceCurrency' => 'EUR'];

        if ($type === 'hourly') {
            $offer['priceSpecification'] = [
                '@type' => 'UnitPriceSpecification',
                'price' => $price,
                'priceCurrency' => 'EUR',
                'unitCode' => 'HUR',
            ];
        }

        return $offer;
    }

    private static function breadcrumb(array $steps): array
    {
        $items = [];
        foreach (array_values($steps) as $index => [$name, $url]) {
            $items[] = ['@type' => 'ListItem', 'position' => $index + 1, 'name' => $name, 'item' => $url];
        }

        return ['@type' => 'BreadcrumbList', 'itemListElement' => $items];
    }

    /**
     * Texte brut, sans balises, limité en longueur. Chaîne vide : null.
     */
    private static function text(mixed $value, int $limit): ?string
    {
        if (! is_string($value) && ! is_numeric($value)) {
            return null;
        }

        $plain = Str::squish(strip_tags(html_entity_decode((string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8')));

        return $plain === '' ? null : Str::limit($plain, $limit);
    }

    /**
     * Retire les champs vides pour ne jamais publier une propriété sans valeur.
     */
    private static function filled(array $node): array
    {
        return array_filter($node, fn ($value) => $value !== null && $value !== '' && $value !== []);
    }
}
