<?php

namespace App\Support;

use Illuminate\Http\Request;

/** Only public pages. No search terms, referrers, emails, tokens or private URLs. */
final class RobotPage
{
    private const PAGES = [
        '/' => 'Accueil de Prokejem',
        '/login' => 'Connexion',
        '/register' => 'Inscription',
        '/prestataires' => 'Annuaire des prestataires',
        '/offres-prestataires' => 'Offres des prestataires',
        '/ads' => 'Liste des annonces',
        '/contact' => 'Contact',
        '/qui-sommes-nous' => 'Qui sommes-nous ?',
        '/services' => 'Annuaire des services',
        '/outils/modifier-pdf' => 'Modifier un PDF scanné',
        '/conseils' => 'Conseils',
        '/mentions-legales' => 'Mentions légales',
        '/politique-confidentialite' => 'Politique de confidentialité',
        '/politique-cookies' => 'Politique des cookies',
        '/conditions-utilisation' => 'Conditions d’utilisation',
        '/conditions-espace-pro' => 'Conditions de l’espace professionnel',
        '/regles-marketplace' => 'Règles de la plateforme',
        '/alternative' => 'Présentation aux particuliers',
        '/alternative/prestataires' => 'Présentation aux prestataires',
        '/auth/google' => 'Connexion avec Google',
        '/auth/google/redirect' => 'Connexion avec Google',
        '/auth/google/callback' => 'Retour de la connexion Google',
    ];

    public static function path(Request $request): ?string
    {
        $path = '/'.ltrim($request->path(), '/');
        if (isset(self::PAGES[$path])) {
            return $path;
        }
        if ($request->routeIs('tools.*')) {
            return ToolCatalog::PAGES[substr($request->route()->getName(), 6)]['path'] ?? null;
        }
        if (strlen($path) <= 224 && (
            ($request->routeIs('services.*', 'guides.show') && preg_match('~^/(services|conseils)(/[a-z0-9-]+){1,3}$~D', $path))
            || ($request->routeIs('profile.public', 'ads.show') && preg_match('~^/(user|ads)/[0-9]+$~D', $path))
        )) {
            return $path;
        }

        return null;
    }

    public static function title(?string $path, string $method): string
    {
        if (isset(self::PAGES[$path])) {
            return self::PAGES[$path];
        }
        if ($path) {
            foreach (ToolCatalog::PAGES as $tool) {
                if ($tool['path'] === $path) {
                    return $tool['name'];
                }
            }
            [$section, $name] = explode('/', ltrim($path, '/'), 2) + [1 => ''];
            $detail = ucfirst(str_replace(['-', '/'], [' ', ' · '], $name));

            return match ($section) {
                'user' => 'Profil public n° '.$detail,
                'ads' => 'Annonce n° '.$detail,
                'services' => 'Services · '.$detail,
                'conseils' => 'Conseil · '.$detail,
                default => 'Page publique',
            };
        }

        return AccountSecurityActivity::VISITS[$method] ?? match ($method) {
            'password' => 'Connexion',
            'google' => 'Retour de la connexion Google',
            default => 'Page non précisée',
        };
    }
}
