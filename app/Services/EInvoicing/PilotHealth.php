<?php

namespace App\Services\EInvoicing;

use App\Models\ElectronicDocument as Document;
use App\Models\SuperPdpConnection as Link;
use App\Models\User;
use App\Services\Recovery\PrivateR2;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

final class PilotHealth
{
    /** No document metadata, tokens or partner calls in the monitor. */
    public static function connections(): Builder
    {
        return Link::where(function ($q) {
            $q->where('failures', '>', 0)->orWhereNotNull('disabled_at');
            if (config('einvoicing.partner.auto_sync') === true) {
                $cutoff = now()->subMinutes(30);
                $q->orWhere(fn ($q) => $q->where('auto_sync', true)
                    ->where(fn ($q) => $q->where('synced_at', '<', $cutoff)
                        ->orWhere(fn ($q) => $q->whereNull('synced_at')->where('updated_at', '<', $cutoff))));
            }
        });
    }

    private const TRANSIT = ['api:uploaded', 'api:validated', 'api:sent', 'api:accepted', 'api:acknowledged', 'fr:200', 'fr:201'];

    private static function delayed(Builder $query): Builder
    {
        return $query->where('direction', 'out')->where('circuit', 'invoice')->whereNotNull('remote_id')
            ->whereIn('state', self::TRANSIT)->where('updated_at', '<', now()->subDay());
    }

    public static function overdue(Builder $query): Builder
    {
        return $query->where(fn ($q) => $q->where('state', 'pending')->where('updated_at', '<', now()->subMinutes(15)))
            ->orWhere(fn ($q) => self::delayed($q));
    }

    public static function alerts(Builder $query): Builder
    {
        return $query->whereIn('state', Document::ALERTS)->orWhere(fn ($q) => self::overdue($q));
    }

    public static function advice(Document $doc): ?string
    {
        return match ($doc->state) {
            'fr:210' => 'Le client a refusé la facture. Consultez le motif dans le journal et contactez-le avant de décider d’une correction. Ne renvoyez pas le même document.',
            'fr:207' => 'Litige signalé. Comparez le motif avec le devis et les justificatifs, puis convenez de la suite avec votre client.',
            'fr:208' => 'Dossier suspendu. Consultez le journal pour identifier le justificatif manquant et contactez votre client.',
            'api:rejected', 'api:invalid', 'fr:213', 'fr:501' => 'Consultez le motif du rejet et contrôlez les identifiants, les montants et la TVA sur la facture source. Conservez l’original.',
            'ppf-error', 'report-error' => 'Vérifiez les données de déclaration et le dernier retour dans le journal avant toute nouvelle démarche.',
            'pending', 'uncertain' => 'Vérifiez la référence du dépôt dans le journal. Ne créez pas de deuxième envoi.',
            default => $doc->direction === 'out' && $doc->circuit === 'invoice' && $doc->remote_id
                && in_array($doc->state, self::TRANSIT, true) && $doc->updated_at?->lt(now()->subDay())
                ? 'Aucune progression enregistrée depuis plus de 24 h. Actualisez le journal si votre accès le permet. Ce délai ne prouve pas un échec.' : null,
        };
    }

    public static function counts(): array
    {
        $base = Document::where('scope', 'member');

        $issue = PrivateR2::issue();

        return [
            ...($issue ? [$issue => 1] : []),
            'Connexions à vérifier' => self::connections()->count(),
            'Déclarations programmées suspendues' => \Illuminate\Support\Facades\DB::table('einvoice_report_tasks')->where('state', 'review')->count(),
            'Demandes sans réponse certaine ou en attente depuis plus de 15 minutes' => (clone $base)
                ->where(fn ($q) => $q->where('state', 'uncertain')
                    ->orWhere(fn ($q) => $q->where('state', 'pending')->where('updated_at', '<', now()->subMinutes(15))))->count(),
            'En transit depuis plus de 24 h' => self::delayed(clone $base)->count(),
            'Refus client' => (clone $base)->where('direction', 'out')->where('state', 'fr:210')->count(),
            'Litiges et suspensions' => (clone $base)->whereIn('state', ['fr:207', 'fr:208'])->count(),
            'Rejets techniques' => (clone $base)->whereIn('state', ['api:invalid', 'api:rejected', 'fr:213', 'fr:501'])->count(),
            'Retours fiscaux à contrôler' => (clone $base)->whereIn('state', ['ppf-error', 'report-error'])->count(),
        ];
    }

    /** Remind the principal in-app at most daily for an unchanged summary, and rearm after recovery. */
    public static function monitor(): void
    {
        $cache = Cache::store('database');
        $key = 'einvoices:monitor:admin';
        $counts = self::counts();
        if (! array_sum($counts)) {
            $cache->forget($key);

            return;
        }
        $email = config('admin.principal_admin.email');
        $admin = filled($email) ? User::where('email', $email)->first() : null;
        if (! $admin?->isPrincipalAdmin()) {
            throw new \DomainException('Administrateur principal indisponible pour le suivi du pilote.');
        }
        $summary = [$admin->id, $counts];
        if ($cache->get($key) !== $summary) {
            InvoiceAlerts::admin('failure', 'incident');
            $cache->put($key, $summary, now()->addDay());
        }
    }
}
