<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Pages publiques « Services » : une adresse propre par catégorie, par métier
 * et par métier + ville.
 *
 * Le catalogue reste celui de MarketplaceCategoryRegistry : cette classe ne
 * fait que lui donner des adresses lisibles et retrouver une entrée à partir
 * de son adresse.
 */
final class ServicePageCatalog
{
    /**
     * @return list<array{name: string, slug: string, icon: string, description: string, trades: list<array{name: string, slug: string}>}>
     */
    public static function categories(): array
    {
        $categories = [];

        foreach (MarketplaceCategoryRegistry::enabledServices() as $name => $definition) {
            $trades = [];
            foreach ($definition['subcategories'] ?? [] as $trade) {
                if (! is_string($trade) || trim($trade) === '') {
                    continue;
                }
                $trades[] = ['name' => $trade, 'slug' => self::slug($trade)];
            }

            $categories[] = [
                'name' => (string) $name,
                'slug' => self::slug((string) $name),
                'icon' => self::icon((string) ($definition['fa_icon'] ?? 'fas fa-briefcase')),
                'description' => (string) ($definition['description'] ?? ''),
                'trades' => $trades,
            ];
        }

        return $categories;
    }

    /**
     * Le catalogue cite une icône absente du jeu gratuit chargé par le site :
     * sans ce remplacement, la catégorie s'affiche avec un cadre vide.
     */
    private static function icon(string $icon): string
    {
        return match ($icon) {
            'fas fa-calendar-star' => 'fas fa-masks-theater',
            default => $icon,
        };
    }

    public static function findCategory(string $slug): ?array
    {
        foreach (self::categories() as $category) {
            if ($category['slug'] === $slug) {
                return $category;
            }
        }

        return null;
    }

    public static function findTrade(array $category, string $slug): ?array
    {
        foreach ($category['trades'] as $trade) {
            if ($trade['slug'] === $slug) {
                return $trade;
            }
        }

        return null;
    }

    /**
     * « Bricolage & Travaux » → « bricolage-travaux », « Coiffeur/Coiffeuse » →
     * « coiffeur-coiffeuse », « Esthéticien(ne) » → « estheticien ».
     */
    public static function slug(string $label): string
    {
        $label = preg_replace('/\([^)]*\)/u', '', $label) ?? $label;
        $label = str_replace(['/', '&', '+'], ' ', $label);

        return Str::slug($label);
    }

    /**
     * Adresse d'une ville saisie par un membre, ou null si la saisie n'est pas
     * un nom de ville exploitable (plusieurs communes, zone décrite en phrase…).
     * Une saisie douteuse ne crée jamais de page.
     */
    public static function citySlug(?string $city): ?string
    {
        $city = Str::squish((string) $city);

        if ($city === '' || mb_strlen($city) > 40) {
            return null;
        }

        // Des lettres, des espaces, des apostrophes et des traits d'union collés : « Saint-Denis », « L'Haÿ-les-Roses ».
        if (! preg_match("/^\p{L}[\p{L}'’ -]*\p{L}$/u", $city) || preg_match('/\s-|-\s/u', $city)) {
            return null;
        }

        $slug = Str::slug($city);

        return $slug === '' ? null : $slug;
    }

    /** « à Lyon », « au Mans », « aux Abymes ». */
    public static function inCity(string $city): string
    {
        if (preg_match('/^Le\s+(.+)$/u', $city, $matches)) {
            return 'au '.$matches[1];
        }

        if (preg_match('/^Les\s+(.+)$/u', $city, $matches)) {
            return 'aux '.$matches[1];
        }

        return 'à '.$city;
    }
}
