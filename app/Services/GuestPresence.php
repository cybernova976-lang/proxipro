<?php

namespace App\Services;

use App\Support\AutomatedTraffic;
use App\Support\ToolCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class GuestPresence
{
    public const INTERVAL = 15;
    public const LIFETIME = 45;

    /** Only public page labels. Never store paths, route parameters or document data. */
    public static function pages(): array
    {
        $pages = [
            'homepage' => 'Accueil',
            'ads.index' => 'Liste des annonces',
            'ads.show' => 'Détail d’une annonce',
            'employment.index' => 'Offres d’emploi',
            'employment.territory' => 'Offres d’emploi par territoire',
            'providers.index' => 'Annuaire des prestataires',
            'profile.public' => 'Profil public',
            'public.provider-offers' => 'Offres pour les prestataires',
            'services.index' => 'Catalogue des services',
            'services.category' => 'Catégorie de services',
            'services.trade' => 'Recherche par métier',
            'services.city' => 'Recherche par métier et ville',
            'demand.create' => 'Publier une demande',
            'login' => 'Connexion',
            'register' => 'Inscription',
            'quote-tool.landing' => 'Découvrir les devis et factures',
            'about' => 'Qui sommes-nous ?',
            'contact.index' => 'Contact',
            'press' => 'Presse',
            'guides.index' => 'Conseils',
            'guides.show' => 'Lecture d’un conseil',
            'landing.alternative' => 'Trouver un professionnel',
            'landing.alternative.providers' => 'Devenir prestataire',
            'legal.cookies' => 'Préférences de mesure d’audience',
            'legal.terms' => 'Conditions d’utilisation',
            'legal.privacy' => 'Confidentialité',
            'legal.mentions' => 'Mentions légales',
            'legal.platform-rules' => 'Règles de la plateforme',
            'legal.pro-terms' => 'Conditions professionnelles',
        ];
        foreach (ToolCatalog::PAGES as $key => $tool) {
            $pages['tools.'.$key] = $tool['name'];
        }

        return $pages;
    }

    public static function allowed(Request $request): bool
    {
        return $request->hasSession() && ! $request->user() && ! UsageAnalytics::isInternal($request)
            && ! AutomatedTraffic::forRequest($request);
    }

    public static function signal(Request $request, array $data): void
    {
        $key = ['session_key' => hash('sha256', $request->session()->getId()), 'tab_id' => $data['tab_id']];
        $now = now()->getTimestampMs();
        // Keep only the last sequence after a tab closes, so a delayed heartbeat cannot reopen it.
        DB::table('guest_presence_leases')->insertOrIgnore($key + ['sequence' => 0, 'expires_ms' => $now]);
        DB::table('guest_presence_leases')->where($key)->where('sequence', '<', $data['sequence'])->update([
            'sequence' => $data['sequence'],
            'page_key' => $data['active'] ? $data['page'] : null,
            'expires_ms' => $now + self::LIFETIME * 1000,
        ]);
    }

    public static function forget(Request $request): void
    {
        if (! $request->hasSession()) {
            return;
        }
        // Login rotates the session before the Login event. The incoming cookie
        // still identifies the previously anonymous session.
        $ids = array_unique(array_filter([$request->cookie(config('session.cookie')), $request->session()->getId()]));
        DB::table('guest_presence_leases')->whereIn('session_key', array_map(fn ($id) => hash('sha256', $id), $ids))->delete();
    }

    /** One browser session, one visible page, even with multiple windows. */
    public static function snapshot(): array
    {
        $active = DB::table('guest_presence_leases')
            ->where('expires_ms', '>', now()->getTimestampMs())->whereNotNull('page_key')
            ->select('page_key')
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY session_key ORDER BY expires_ms DESC, tab_id DESC) AS position_in_session');
        $counts = DB::query()->fromSub($active, 'active_tabs')->where('position_in_session', 1)
            ->select('page_key')->selectRaw('COUNT(*) AS visitors')->groupBy('page_key')
            ->orderByDesc('visitors')->orderBy('page_key')->get();
        $labels = self::pages();
        $pages = $counts->map(fn ($row) => [
            'label' => $labels[$row->page_key] ?? 'Autre page publique',
            'count' => (int) $row->visitors,
        ])->all();

        return ['count' => array_sum(array_column($pages, 'count')), 'pages' => $pages,
            'time' => now('Indian/Mayotte')->format('H:i:s')];
    }
}
