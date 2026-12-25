<?php

namespace App\Services\EInvoicing;

use App\Models\ElectronicDocument;
use App\Models\SuperPdpConnection as Link;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/** One signed-off business operation, including its identity checks. Never queue a file or a credential. */
final class OperationApproval
{
    // Each entry describes the full network scope and indicative marginal cost, in euro cents excluding VAT.
    public const ACTIONS = [
        'connect' => ['Raccordement', 'SIREN, autorisation OAuth et vérification d’identité. Une vérification peut être facturée.', 200],
        'inspect' => ['Actualisation du dossier', 'Identité, entreprise et adresses de réception.', 0],
        'revoke' => ['Révocation de l’accès', 'Retrait de l’autorisation technique. L’accès local est déjà suspendu.', 0],
        'lookup' => ['Recherche du destinataire', 'SIREN du client dans l’annuaire. Aucune facture jointe.', 0],
        'review' => ['Vérification de l’adresse', 'Consultation de l’annuaire avec le SIREN du destinataire.', 0],
        'send' => ['Envoi réel de facture', 'Adresse vérifiée à nouveau, fichier Factur-X complet transmis pour validation puis dépôt auprès du destinataire.', 1],
        'reconcile' => ['Recherche d’un dépôt', 'Consultation des dépôts récents pour retrouver une transmission incertaine.', 0],
        'sync' => ['Relève manuelle', 'Lecture de 100 événements au maximum et, si la réception est autorisée, import d’un seul original au maximum.', 1],
        'dossier' => ['Suivi d’une facture', 'Identifiant de la facture et lecture de son historique.', 0],
        'reply' => ['Réponse au fournisseur', 'Identifiant de la facture, décision et motif éventuel transmis au fournisseur.', 0],
        'report' => ['Transmission fiscale', 'Données de transaction ou d’encaissement destinées à l’administration fiscale. Pour un dépôt international, validation et transmission du fichier complet.', 1],
        'report_status' => ['Suivi fiscal', 'Consultation des retours de déclaration pour cette remise.', 0],
        'publisher' => ['Contrôle de PROKEJEM', 'Authentification technique et lecture de l’identité de l’éditeur.', 0],
        'register' => ['Vérification au registre', 'Transmission du SIRET au registre public des entreprises.', 0],
    ];

    public const STATES = [
        'pending' => 'À valider', 'approved' => 'Accord à utiliser', 'denied' => 'Refusée',
        'withdrawn' => 'Accord retiré', 'claimed' => 'En cours · à contrôler si interrompue',
        'done' => 'Action exécutée', 'failed' => 'Interrompue · résultat à vérifier',
        'expired' => 'Expirée', 'redirected' => 'Raccordement lancé',
    ];

    private static bool $authorized = false;

    public static function enforced(): bool
    {
        // Only isolated tests of the underlying protocol may bypass the approval workflow.
        return ! app()->runningInConsole() || ! app()->runningUnitTests() || config('einvoicing.controlled') === true;
    }

    public static function guardNetwork(): void
    {
        if (self::enforced() && ! self::$authorized) {
            throw new DomainException('Cette opération exige une validation préalable.');
        }
    }

    public static function document(string $action, ElectronicDocument $doc, array $fields = [], mixed $binding = null): array
    {
        $meta = $doc->metadata;
        $summary = array_filter([
            'Dossier' => $doc->id, 'Référence' => $meta['number'] ?? $doc->reference,
            'Montant' => is_numeric($meta['total'] ?? null) ? number_format($meta['total'], 2, ',', ' ').' '.($meta['currency'] ?? '') : null,
            'Destinataire' => $meta['address'] ?? $meta['buyer'] ?? null,
            'Fournisseur' => $meta['seller'] ?? null,
        ]) + $fields;

        return [$action, $summary, [$doc->user_id, $doc->digest, $doc->reference, $doc->remote_id,
            $doc->direction, $doc->circuit, $doc->state, $meta, $binding]];
    }

    public static function pending(): int
    {
        return DB::table('einvoice_approvals')->where('state', 'pending')->where('expires_at', '>', now())->count();
    }

    public static function describe(object $row): object
    {
        if (in_array($row->state, ['pending', 'approved'], true) && now()->gte($row->expires_at)) {
            $row->state = 'expired';
        }
        $row->details = json_decode(Crypt::decryptString($row->summary), true, flags: JSON_THROW_ON_ERROR);
        [$row->title, $row->description] = self::ACTIONS[$row->action];
        $row->label = self::STATES[$row->state];

        return $row;
    }

    public static function decide(User $actor, int $id, array $data): void
    {
        abort_unless($actor->is_active && $actor->isPrincipalAdmin(), 403);
        DB::transaction(function () use ($actor, $id, $data) {
            $row = DB::table('einvoice_approvals')->lockForUpdate()->find($id);
            abort_unless($row, 404);
            $approve = $data['decision'] === 'approved';
            if (! in_array($data['decision'], ['approved', 'denied', 'withdrawn'], true)
                || $row->state !== ($data['decision'] === 'withdrawn' ? 'approved' : 'pending')
                || ! hash_equals($row->fingerprint, (string) $data['fingerprint']) || now()->gte($row->expires_at)
                || ($approve && (($row->user_id == $actor->id && ! in_array($row->action, ['publisher', 'register'], true))
                    || $row->siren !== ($data['siren'] ?? '') || ! filter_var($data['confirm'] ?? null, FILTER_VALIDATE_BOOLEAN)))) {
                throw new DomainException('Vérifiez le SIREN et la confirmation. Cette demande peut aussi avoir expiré ou déjà été traitée.');
            }
            DB::table('einvoice_approvals')->where('id', $id)->update([
                'actor_id' => $actor->id, 'state' => $data['decision'], 'decided_at' => now(),
                'expires_at' => $approve ? now()->addHour() : now(),
            ]);
            $owner = User::findOrFail($row->user_id);
            InvoiceAlerts::decision($owner, $id, $data['decision']);
        });
    }

    private static function principal(?int $id): bool
    {
        $admin = $id ? User::find($id) : null;

        return $admin?->is_active && $admin->isPrincipalAdmin();
    }

    /** The caller must pass the exact payload to bind, including any external destination. */
    private static function claim(User $user, ?Link $link, array $operation): int
    {
        $action = $operation[0] ?? '';
        if (! isset(self::ACTIONS[$action]) || ! $user->is_active) {
            throw new DomainException('Opération non autorisée.');
        }
        $siret = preg_replace('/\s+/', '', (string) match ($action) {
            'publisher' => config('legal.registration_number'),
            'register' => $operation[1]['SIRET'],
            default => $user->siret,
        });
        $siren = $action === 'revoke' ? $link->siren : substr($siret, 0, 9);
        if (! preg_match('/^\d{9}$/D', $siren)) {
            throw new DomainException('Vérifiez le SIREN de cette entreprise.');
        }
        $fields = ['Entreprise' => $action === 'publisher' ? 'PROKEJEM' : ($link?->company_name ?: $user->company_name ?: 'Compte n° '.$user->id),
            'SIRET ou SIREN' => $siret] + ($operation[1] ?? []);
        $cost = self::ACTIONS[$action][2];
        // PartnerAccess serializes all operations for this company. Recheck the daily budget under lock.
        $trust = InvoiceTrust::active($user, $link, $action);
        if ($trust && $action === 'send' && InvoiceTrust::used($siren) >= $trust->daily_limit) {
            $fields['Validation'] = 'Plafond quotidien atteint · accord individuel requis';
            $trust = null;
        }
        if ($trust && $action === 'send' && PartnerGrants::latest($link)?->monthly_limit
            && ! RecurringExchange::reserve($user, $link, 'send', (string) ($fields['Dossier'] ?? hash('sha256', serialize($operation))))) {
            $fields['Validation'] = 'Plafond mensuel atteint · accord individuel requis';
            $trust = null;
        }
        $fingerprint = hash_hmac('sha256', serialize([
            self::ACTIONS[$action], $operation, $fields, $user->id, $siren, config('einvoicing.partner.client_id'),
            $link?->id, $link?->company_id, $link?->request_reception, $link?->controlled_ref,
            $link ? PartnerGrants::latest($link)?->id : null,
            $action === 'sync' ? [$link->incoming_cursor, $link->event_cursor] : null,
            PilotTrial::find($user)?->revision, PartnerAccess::lastDecision($user)?->id,
            PilotAdmission::current($user)?->version, $trust?->id, config('einvoicing.controlled'),
        ]), config('app.key'));

        // Commit the request before returning a waiting message. No HTTP inside a database transaction.
        [$id, $ready] = DB::transaction(function () use ($user, $siren, $action, $fingerprint, $fields, $cost, $trust) {
            User::lockForUpdate()->findOrFail($user->id);
            $table = DB::table('einvoice_approvals');
            $row = (clone $table)->where('user_id', $user->id)->where('fingerprint', $fingerprint)
                ->whereIn('state', ['approved', 'pending'])->where('expires_at', '>', now())->lockForUpdate()->first();
            if ($row && ! $trust) {
                if ($row->state === 'pending') {
                    return [$row->id, false];
                }
                if (! self::principal($row->actor_id)) {
                    throw new DomainException('Cette autorisation doit être retirée puis renouvelée.');
                }
                $claimed = $table->where('id', $row->id)->where('state', 'approved')->where('expires_at', '>', now())
                    ->update(['state' => 'claimed', 'used_at' => now()]);
                if (! $claimed) {
                    throw new DomainException('Accord expiré ou déjà utilisé.');
                }

                return [$row->id, true];
            }
            $id = $table->insertGetId([
                'action' => $action, 'user_id' => $user->id, 'siren' => $siren, 'fingerprint' => $fingerprint,
                'summary' => Crypt::encryptString(json_encode($fields, JSON_THROW_ON_ERROR)),
                'trust_id' => $trust?->id, 'actor_id' => $trust?->actor_id, 'used_at' => $trust ? now() : null,
                'estimated_cents' => $cost, 'state' => $trust ? 'claimed' : 'pending', 'created_at' => now(), 'expires_at' => now()->addDay(),
            ]);
            if (! $trust) {
                InvoiceAlerts::approval($id);
            }

            return [$id, (bool) $trust];
        });
        if (! $ready) {
            throw new ApprovalRequired("Demande n° $id en attente de validation. Aucune donnée transmise. Après accord, reprenez la même action dans l’heure.");
        }

        return $id;
    }

    /** Polling and the fiscal task runner cannot create or consume one-off transmission tickets. */
    public static function recurring(User $user, Link $link, array $operation, callable $work): mixed
    {
        RecurringExchange::validate($user, $link, $operation);
        if (self::$authorized) {
            throw new DomainException('Opération imbriquée refusée.');
        }
        try {
            self::$authorized = true;

            return $work();
        } finally {
            self::$authorized = false;
        }
    }

    public static function execute(User $user, ?Link $link, array $operation, callable $work): mixed
    {
        if (! self::enforced()) {
            return $work(null);
        }
        // A SIREN may have several establishments. Serialize the daily check and the reservation,
        // never the partner request. A failed lock acquisition must not start a transmission.
        if (($operation[0] ?? null) === 'send') {
            $siren = substr(preg_replace('/\s+/', '', (string) $user->siret), 0, 9);
            $lock = \Illuminate\Support\Facades\Cache::store('database')->lock('einvoices:daily:'.$siren, 60);
            if (! $lock->get()) {
                throw new DomainException('Un dépôt est en préparation pour cette entreprise. Réessayez dans quelques instants.');
            }
            try {
                $id = self::claim($user, $link, $operation);
            } finally {
                $lock->release();
            }
        } else {
            $id = self::claim($user, $link, $operation);
        }

        return self::perform($id, $work, $operation[0] === 'connect' ? 'redirected' : 'done');
    }

    /** The server-side OAuth session binds this ticket to one PKCE state, consumed by PartnerOnboarding. */
    public static function complete(User $user, array $attempt, callable $work): mixed
    {
        if (! self::enforced()) {
            return $work();
        }
        $id = $attempt['approval'] ?? 0;
        $ticket = DB::table('einvoice_approvals')->where('id', $id)->where('user_id', $user->id)
            ->where('siren', $attempt['siren'])->where('action', 'connect')->where('state', 'redirected');
        if (! self::principal((clone $ticket)->value('actor_id')) || ! $ticket->update(['state' => 'claimed', 'finished_at' => null])) {
            throw new DomainException('Ce raccordement doit être autorisé à nouveau.');
        }

        return self::perform($id, $work, 'done');
    }

    private static function perform(int $id, callable $work, string $success): mixed
    {
        $state = 'failed';
        try {
            self::$authorized = true;
            $result = $work($id);
            $state = $success;

            return $result;
        } finally {
            self::$authorized = false;
            DB::table('einvoice_approvals')->where('id', $id)->where('state', 'claimed')
                ->update(['state' => $state, 'finished_at' => now()]);
            try {
                InvoiceAlerts::finished($id, $state);
            } catch (\Throwable) {
                logger()->error('Suivi de la validation indisponible', ['ticket' => $id]);
            }
        }
    }
}
