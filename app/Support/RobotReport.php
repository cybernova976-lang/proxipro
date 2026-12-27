<?php

namespace App\Support;

final class RobotReport
{
    public static function trafficArea(?string $method): string
    {
        return match ($method) {
            'probe' => 'Adresses techniques protégées',
            'login_read' => 'Pages de connexion et d’inscription',
            'auth_write' => 'Formulaires de sécurité',
            'all' => 'Ensemble du site',
            default => 'Zone non précisée',
        };
    }

    /** Describe the likely purpose separately from what the server actually observed. */
    public static function describe(object $row): array
    {
        $agent = $row->agent_key;
        $event = $row->action;
        $blocked = $event === 'traffic_limit';
        $origin = $row->origin_state;
        $inspection = $origin === 'mismatch';
        $credential = $event === 'login' && in_array($row->outcome, ['limited', 'invalid'], true);
        $page = RobotPage::title($row->public_path, $row->method);
        $name = AutomatedTraffic::LABELS[$agent] ?? 'Robot non identifié';
        [$symbol, $activity] = match ($agent) {
            'read_aloud' => ['volume-high', 'Lecture à voix haute d’une page à la demande d’un utilisateur.'],
            'google_lens' => ['camera', 'Recherche visuelle avec Google Lens.'],
            'google_inspect' => ['magnifying-glass', 'Vérification de la page avec un outil de Google.'],
            'google_ads' => ['bullhorn', 'Vérification d’une page de destination publicitaire.'],
            'google_other' => ['globe', 'Exploration par un service de Google.'],
            'amazon_search', 'bing', 'google', 'qwant', 'apple', 'duckduckgo', 'linkup', 'oai_search'
                => ['magnifying-glass', 'Exploration pour un moteur de recherche. L’indexation reste à confirmer.'],
            'meta_indexer' => ['magnifying-glass', 'Exploration des pages publiques pour la recherche dans Meta AI.'],
            'preview', 'whatsapp', 'meta', 'twitter', 'linkedin', 'slack', 'telegram', 'discord'
                => ['share-nodes', 'Préparation possible d’un aperçu de lien avec titre, image et description.'],
            'chatgpt', 'linkup_user' => ['comment', 'Consultation probable à la demande d’un utilisateur.'],
            'gpt' => ['robot', 'Collecte possible de contenu public pour les modèles d’OpenAI.'],
            'directory', 'shap' => ['address-book', 'Recherche possible d’informations publiques sur l’entreprise.'],
            'semrush', 'ahrefs' => ['chart-line', 'Analyse probable du référencement et des liens de la page.'],
            'meta_agent', 'amazon', 'openai' => ['globe', 'Consultation automatisée de contenu public.'],
            'internal' => ['circle-check', 'Prokejem a vérifié la disponibilité de sa page de connexion.'],
            'monitor' => ['wrench', 'Un outil technique a consulté cette page. Son opérateur reste inconnu.'],
            'direct' => ['link', 'Accès direct à l’adresse de retour Google sans demande en cours.'],
            default => ['robot', 'Requête automatisée probable. Le service à l’origine du passage reste inconnu.'],
        };
        $source = match ($origin) {
            'verified' => 'Origine vérifiée',
            'internal' => 'Contrôle interne confirmé',
            'mismatch' => 'Origine non concordante',
            'unavailable' => 'Vérification indisponible',
            'declared' => in_array($agent, ['direct', 'other'], true) ? 'Origine inconnue' : 'Nom déclaré uniquement',
            default => 'Ancien relevé · origine non vérifiée',
        };
        $risk = $blocked || $credential ? 'high' : ($inspection || $event === 'login' ? 'review' : 'low');
        $level = match ($risk) {
            'high' => $blocked ? 'Trafic limité' : 'Accès refusé',
            'review' => 'À vérifier',
            default => in_array($agent, ['other', 'tphotobot', 'halobot', 'krakobot'], true) ? 'Risque indéterminé' : 'Risque faible',
        };
        $public = $event === 'exploration' && in_array($row->method, ['public_page', 'tools'], true);
        $result = $public ? 'Exclu des statistiques de visiteurs' : 'Page consultée sans accès à un compte';
        if ($inspection) {
            $activity = 'La source ne figure pas sur la liste officielle de ce service. Son nom peut avoir été emprunté.';
        }
        if ($event === 'login') {
            $activity = $row->method === 'google' && $row->outcome === 'expired'
                ? 'Retour Google sans session valide'
                : (AccountSecurityActivity::METHODS[$row->method] ?? 'Connexion').' · '.(AccountSecurityActivity::OUTCOMES[$row->outcome] ?? 'Demande interrompue');
            $result = 'Aucune connexion ouverte';
        } elseif (in_array($row->method, ['google_return', 'google_start'], true)) {
            $activity = AccountSecurityActivity::VISITS[$row->method].'.';
            $result = 'Aucune connexion ouverte';
        }
        if ($blocked) {
            $symbol = 'shield-halved';
            $source = 'Mesure de protection';
            $page = self::trafficArea($row->method);
            $limit = \App\Http\Middleware\TrafficGuard::LIMITS[$row->method] ?? null;
            $activity = $limit ? 'Plus de '.$limit.' requêtes en 30 secondes depuis la même source. Les requêtes en excès ont été refusées.'
                : 'Prokejem a limité temporairement les requêtes répétées.';
            $result = 'Limitation automatique appliquée';
        }

        return compact('name', 'page', 'activity', 'source', 'symbol', 'result', 'level', 'risk');
    }
}
