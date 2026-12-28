<?php

namespace App\Support;

use App\Services\GuestPresence;
use App\Services\UsageAnalytics;
use Illuminate\Http\Request;

final class MemberPage
{
    public const STATES = [
        'browser' => 'Rubrique masquée par le navigateur',
        'hidden' => 'Rubrique masquée',
        'internal' => 'Visite interne exclue',
        'unknown' => 'Page non répertoriée',
        'legacy' => 'Page à recharger sur l’appareil',
        'unavailable' => 'Rubrique indisponible sur cet appareil',
    ];

    public static function exclusion(Request $request): ?string
    {
        if (UsageAnalytics::browserPrivacy($request)) {
            return 'browser';
        }

        return UsageAnalytics::isInternal($request) ? 'internal' : null;
    }

    /** A closed vocabulary. No path, parameter, title, recipient or document identifier. */
    public static function labels(): array
    {
        return GuestPresence::pages() + [
            'feed' => 'Fil d’actualité',
            'client.dashboard' => 'Tableau de bord',
            'client-activity.index' => 'Mon activité',
            'demands.tracking' => 'Suivi des demandes',
            'ads.myads' => 'Mes annonces',
            'ads.create' => 'Publication d’une annonce',
            'ads.edit' => 'Modification d’une annonce',
            'saved-ads.index' => 'Favoris',
            'saved-searches.index' => 'Mes alertes',
            'service-orders.index' => 'Mes missions',
            'proposals.index' => 'Propositions',
            'notifications.index' => 'Notifications',
            'profile.show' => 'Mon profil',
            'profile.edit' => 'Modification du profil',
            'settings.index' => 'Paramètres',
            'messages.index' => 'Messagerie',
            'subscriptions.index' => 'Abonnements',
            'pricing.index' => 'Tarifs',
            'boost.show' => 'Mise en avant d’une annonce',
            'lost-items.index' => 'Objets perdus',
            'pro.onboarding' => 'Activation de l’espace pro',
            'pro.dashboard' => 'Espace pro',
            'pro.opportunities' => 'Opportunités',
            'pro.clients' => 'Gestion des clients',
            'pro.quotes' => 'Devis',
            'pro.quotes.create' => 'Création de devis',
            'pro.invoices' => 'Factures',
            'pro.invoices.create' => 'Création de facture',
            'pro.einvoices.index' => 'Facturation électronique',
            'pro.documents' => 'Documents professionnels',
            'pro.agenda' => 'Agenda',
            'tools.qr-generator' => 'Création de QR code',
            'private' => 'Espace privé',
        ];
    }

    public static function forPage(Request $request, bool $privateDocument): ?string
    {
        if (UsageAnalytics::isInternal($request)) {
            return null;
        }

        return self::section($request, $privateDocument);
    }

    public static function section(Request $request, bool $privateDocument): ?string
    {
        if ($privateDocument) {
            return 'private';
        }

        $name = $request->route()?->getName();
        if (isset(self::labels()[$name])) {
            return $name;
        }

        return match (true) {
            $request->routeIs('messages.*') => 'messages.index',
            $request->routeIs('home', 'dashboard.*') => 'client.dashboard',
            $request->routeIs('proposals.*') => 'proposals.index',
            $request->routeIs('profile.*') => 'profile.show',
            $request->routeIs('lost-items.*') => 'lost-items.index',
            $request->routeIs('pro.invoices.*') => 'pro.invoices',
            $request->routeIs('pro.quotes.*') => 'pro.quotes',
            $request->routeIs('pro.einvoices.*') => 'pro.einvoices.index',
            $request->routeIs('pro.*') => 'pro.dashboard',
            $request->routeIs('settings.*', 'billing.*', 'tool-documents.*', 'verification.*') => 'private',
            default => null,
        };
    }
}
