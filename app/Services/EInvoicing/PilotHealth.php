<?php

namespace App\Services\EInvoicing;

use App\Models\ElectronicDocument as Document;
use App\Models\SuperPdpConnection as Link;
use App\Models\User;
use App\Notifications\EInvoicePilotAlert;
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

    public static function counts(): array
    {
        $base = Document::where('scope', 'member');

        $issue = PrivateR2::issue();

        return [
            ...($issue ? [$issue => 1] : []),
            'Connexions à vérifier' => self::connections()->count(),
            'Demandes sans réponse certaine ou en attente depuis plus de 15 minutes' => (clone $base)
                ->where(fn ($q) => $q->where('state', 'uncertain')
                    ->orWhere(fn ($q) => $q->where('state', 'pending')->where('updated_at', '<', now()->subMinutes(15))))->count(),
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
            $admin->notify(new EInvoicePilotAlert);
            $cache->put($key, $summary, now()->addDay());
        }
    }
}
