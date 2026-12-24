<?php

namespace App\Services\EInvoicing;

use App\Models\ElectronicDocument as Document;
use App\Models\PublisherWorkspace;
use App\Models\User;
use App\Services\Recovery\PrivateR2;
use Carbon\CarbonImmutable;

final class PilotRollout
{
    /** Read local milestones only. There is deliberately no action to promote a member here. */
    public static function publisher(PublisherWorkspace $space, bool $selected, bool $checked, ?object $archive, bool $incident): array
    {
        $user = $space->user_id ? User::find($space->user_id) : null;
        $active = $user && $space->matches($user);
        $link = $active ? PartnerAccess::link($user) : null;
        $verified = $active && PartnerAccess::verified($user, $link);
        $address = $verified && in_array('active', $link->addresses ?? [], true);
        $connected = $selected && $checked && $address;
        $checkedAt = $verified ? $link->checked_at : null;
        $proof = $verified ? PilotExchangeCheck::last($link) : null;
        $exchanges = PilotExchangeCheck::progress($verified ? $user : null, $proof);
        $recent = $archive && ! $archive->missing && ! $archive->failed
            && CarbonImmutable::parse($archive->checked_at, 'UTC')->gt(now('UTC')->subHours(36));
        $steps = [
            'Espace privé activé par le destinataire' => $active,
            'Application de production vérifiée depuis moins de 24 h' => $checked && $selected,
            'Identité et autorisation confirmées par SUPER PDP' => $verified,
            'Adresse de réception confirmée dans l’annuaire' => $address,
            'Conservation contrôlée et sauvegarde indépendante récente' => $recent && PrivateR2::hasRecentBackup(),
            'Aucun incident ou envoi incertain en attente' => ! $incident && ! ($proof['failed'] ?? false),
        ];
        $next = match (true) {
            $space->activated_at && ! $active => 'Vérifier le compte initial. Aucun autre profil ne peut le remplacer.',
            ! $space->activated_at && ! $space->expires_at => 'Adresser une invitation privée au représentant.',
            ! $space->activated_at && ($space->expires_at->isPast() || $space->failures >= 5) => 'Renouveler le code pour le même destinataire.',
            ! $active => 'Attendre que le destinataire active son espace privé.',
            ! $selected || ! $checked => 'Vérifier la sélection du pilote et la connexion de l’éditeur.',
            $incident || ($proof['failed'] ?? false) => 'Vérifier le journal et les originaux avant toute nouvelle opération.',
            ! PartnerAccess::enabled($user) => 'Accès suspendu. Vérifier la décision du pilote et la configuration de l’application.',
            $link && ! $verified => 'Vérifier l’état de l’autorisation dans l’espace professionnel avant de poursuivre.',
            ! $verified => 'Le représentant doit terminer l’autorisation depuis son espace professionnel.',
            ! $address => 'Vérifier la réception auprès de SUPER PDP avant de poursuivre.',
            in_array(false, $steps, true) => 'Vérifier la conservation et la sauvegarde indépendante.',
            PartnerAccess::verificationOnly($user) => 'Vérification seule. Les échanges restent fermés. Attendre une opération réelle éligible avant de décider de leur ouverture.',
            ! ($proof['sent'] ?? false) || ! $proof['delivered'] || ! $proof['received'] => 'Après un échange réel, contrôler les originaux depuis le compte pilote. Les simulations sont exclues.',
            default => 'Examiner les résultats avant d’inviter une autre entreprise volontaire en vérification seule.',
        };

        return compact('steps', 'next', 'connected', 'checkedAt', 'exchanges');
    }

    public static function volume(): array
    {
        $now = now('Europe/Paris');
        $base = Document::where('scope', 'member')->where('remote_id', '>', 0);
        $count = static fn (string $direction, string $token) => (clone $base)->where('direction', $direction)
            ->whereHas('events', fn ($query) => $query->where('token', $token)
                ->whereBetween('created_at', [$now->copy()->startOfMonth()->utc(), $now->copy()->utc()]))->count();
        $sent = $count('out', 'result-submit');
        $received = $count('in', 'original');

        return ['month' => $now->format('m/Y'), 'sent' => $sent, 'received' => $received, 'total' => $sent + $received];
    }
}
