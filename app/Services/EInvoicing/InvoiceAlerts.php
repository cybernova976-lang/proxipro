<?php

namespace App\Services\EInvoicing;

use App\Mail\InvoiceDecisionMail;
use App\Models\User;
use App\Notifications\EInvoicePilotAlert;
use App\Services\SmsSender;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use NotificationChannels\WebPush\WebPushChannel;
use Throwable;

/** Transactional outbox. Only identifiers are persisted. SMTP and Web Push never run inside the approval transaction. */
final class InvoiceAlerts
{
    public const GROUPS = [
        'connect' => 'Accès et raccordement', 'send' => 'Envois et annuaire',
        'receive' => 'Réception, réponses et suivi', 'report' => 'Déclarations fiscales',
        'failure' => 'Échecs et incidents', 'cost' => 'Budget et frais',
        'unusual' => 'Plafond atteint ou activité inhabituelle', 'direct' => 'Dépôt direct réussi',
    ];

    private const REMINDERS = [
        'remind30' => [30, ['push']], 'remind120' => [120, ['mail']], 'remind720' => [720, ['bell', 'push', 'mail']],
    ];

    public static function defaults(): array
    {
        return ['direct' => ['bell']] + array_fill_keys(array_keys(self::GROUPS), ['bell', 'mail', 'push']);
    }

    private static function principal(): ?User
    {
        $email = config('admin.principal_admin.email');
        $admin = $email ? User::where('email', $email)->first() : null;

        return $admin?->isPrincipalAdmin() && $admin->is_active ? $admin : null;
    }

    public static function approval(int $id): void
    {
        $row = DB::table('einvoice_approvals')->find($id);
        $kind = match ($row->action) {
            'connect', 'inspect', 'register', 'revoke', 'publisher' => 'connect',
            'sync', 'reply', 'dossier', 'reconcile' => 'receive',
            'report', 'report_status' => 'report',
            default => 'send',
        };
        $admin = self::principal();
        if (! $admin) {
            return;
        }
        self::queue($admin, true, $kind, 'requested', $id);
        foreach (self::REMINDERS as $event => [$minutes, $channels]) {
            self::queue($admin, true, $kind, $event, $id, $channels, $minutes);
        }
    }

    public static function admin(string $kind, string $event, ?int $id = null, ?string $key = null): void
    {
        if ($admin = self::principal()) {
            self::queue($admin, true, $kind, $event, $id, key: $key);
        }
    }

    public static function finished(int $id, string $state): void
    {
        $row = DB::table('einvoice_approvals')->find($id);
        if ($state === 'failed') {
            self::admin('failure', 'failed', $id);
            if (DB::table('einvoice_approvals')->where('user_id', $row->user_id)->where('state', 'failed')
                ->where('finished_at', '>=', now()->subHour())->count() >= 3) {
                self::admin('unusual', 'unusual', $id, $row->user_id.'-'.now()->format('YmdH'));
            }
        }
        if ($row->action === 'send' && $row->trust_id) {
            if ($state === 'done') {
                self::admin('direct', 'direct', $id);
            }
            $limit = DB::table('einvoice_trust_events')->where('id', $row->trust_id)->value('daily_limit');
            if ($limit && InvoiceTrust::used($row->siren) >= $limit) {
                self::admin('unusual', 'limit', $id, $row->siren.'-'.now('Europe/Paris')->format('Ymd'));
            }
        }
    }

    public static function decision(User $owner, int $id, string $decision): void
    {
        DB::table('einvoice_alerts')->where('approval_id', $id)->where('status', 'pending')
            ->whereIn('event', ['requested', 'approved', 'resume', ...array_keys(self::REMINDERS)])
            ->update(['status' => 'cancelled', 'updated_at' => now()]);
        if ($owner->isAdmin()) {
            return;
        }
        $preferences = InvoiceContacts::preferences($owner);
        self::queue($owner, false, 'decision', $decision, $id, ['bell', 'push', $preferences['sms'] ? 'sms' : 'mail']);
        if ($decision === 'approved') {
            self::queue($owner, false, 'decision', 'resume', $id, ['push'], 30);
        }
    }

    private static function queue(User $user, bool $admin, string $kind, string $event, ?int $id,
        array $channels = ['bell', 'mail', 'push'], int $delay = 0, ?string $key = null): void
    {
        $key ??= $id ?? (string) Str::uuid();
        $new = [];
        foreach ($channels as $channel) {
            $dedup = hash('sha256', implode('|', [$user->id, $kind, $event, $channel, $key]));
            if (! DB::table('einvoice_alerts')->insertOrIgnore([
                'user_id' => $user->id, 'admin' => $admin, 'approval_id' => $id,
                'kind' => $kind, 'event' => $event, 'channel' => $channel, 'dedup' => $dedup,
                'due_at' => now()->addMinutes($delay), 'created_at' => now(), 'updated_at' => now(),
            ])) {
                continue;
            }
            if (! $delay) {
                $item = DB::table('einvoice_alerts')->where('dedup', $dedup)->first();
                if ($channel === 'bell') {
                    self::deliver($item);
                } else {
                    $new[] = $item->id;
                }
            }
        }
        if ($new && ! app()->runningInConsole()) {
            app()->terminating(function () use ($new) {
                if (DB::transactionLevel() === 0) {
                    self::drain($new);
                }
            });
        }
    }

    public static function drain(?array $ids = null): void
    {
        if ($ids === null) {
            // A crashed sender may already have handed a message to the external provider.
            DB::table('einvoice_alerts')->where('status', 'sending')->where('updated_at', '<', now()->subMinutes(15))
                ->update(['status' => 'uncertain', 'updated_at' => now()]);
            DB::table('einvoice_alerts')->where('created_at', '<', now()->subDays(60))
                ->whereNotIn('status', ['pending', 'sending'])->delete();
        }
        $rows = DB::table('einvoice_alerts')->where('status', 'pending')->where('due_at', '<=', now())
            ->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))
            ->orderBy('due_at')->orderBy('id')->limit(100)->get();
        foreach ($rows as $item) {
            self::deliver($item);
        }
    }

    private static function deliver(object $item): void
    {
        if (! DB::table('einvoice_alerts')->where('id', $item->id)->where('status', 'pending')
            ->where('due_at', '<=', now())->update(['status' => 'sending', 'attempts' => DB::raw('attempts + 1'), 'updated_at' => now()])) {
            return;
        }
        $changes = ['updated_at' => now()];
        try {
            $changes['status'] = self::send($item);
        } catch (Throwable) {
            // Do not log addresses, provider responses, tokens or message bodies.
            $changes['status'] = 'failed';
            if ($item->channel === 'sms') {
                $owner = User::find($item->user_id);
                if ($owner) {
                    self::queue($owner, false, $item->kind, $item->event === 'used' ? 'approved' : $item->event, $item->approval_id, ['mail']);
                }
            } elseif ($item->attempts < 2) {
                $changes['status'] = 'pending';
                $changes['due_at'] = now()->addMinutes($item->attempts ? 10 : 2);
            }
        }
        DB::table('einvoice_alerts')->where('id', $item->id)->update($changes);
    }

    private static function send(object $item): string
    {
        $user = User::find($item->user_id);
        $row = $item->approval_id ? DB::table('einvoice_approvals')->find($item->approval_id) : null;
        if (! $user?->is_active || ($item->admin ? ! $user->isPrincipalAdmin() : ($user->isAdmin() || $row?->user_id != $user->id))
            || ($item->approval_id && ! $row) || now()->subDay()->gt($item->created_at)) {
            return 'cancelled';
        }
        if ($item->admin) {
            $allowed = InvoiceContacts::settings()->channels[$item->kind] ?? [];
            if (! in_array($item->channel, $allowed, true)) {
                return 'disabled';
            }
        }
        if ($row) {
            // A fast user may already have resumed the operation before the mail worker runs.
            if ($item->event === 'approved' && $row->used_at && in_array($row->state, ['claimed', 'redirected', 'done', 'failed'], true)) {
                $item->event = 'used';
            }
            $expected = match ($item->event) {
                'requested', 'remind30', 'remind120', 'remind720' => 'pending',
                'resume', 'approved' => 'approved',
                'withdrawn', 'denied' => $item->event,
                default => null,
            };
            if ($expected && ($row->state !== $expected
                || (in_array($expected, ['pending', 'approved'], true) && now()->gte($row->expires_at)))) {
                return 'cancelled';
            }
            // Do not deliver a burst of old reminders when the scheduler restarts.
            if ($expected === 'pending') {
                $age = (int) \Illuminate\Support\Carbon::parse($row->created_at)->diffInMinutes(now());
                foreach (self::REMINDERS as [$minutes, $channels]) {
                    if ($age >= $minutes && $minutes > (self::REMINDERS[$item->event][0] ?? 0)
                        && in_array($item->channel, $channels, true)) {
                        return 'cancelled';
                    }
                }
            }
        }

        $signal = self::message($item, $row);
        if ($item->channel === 'bell') {
            $user->notifyNow($item->kind === 'cost' ? new \App\Notifications\EInvoiceCostAlert : new EInvoicePilotAlert(signal: $signal), ['database']);
        } elseif ($item->channel === 'push') {
            if ((! $item->admin && ! InvoiceContacts::preferences($user)['push'])
                || ! config('webpush.vapid.public_key') || ! config('webpush.vapid.private_key')
                || ! $user->pushSubscriptions()->exists()) {
                return 'disabled';
            }
            $user->notifyNow(new EInvoicePilotAlert(signal: $signal), [WebPushChannel::class]);
        } elseif ($item->channel === 'sms') {
            if (! InvoiceContacts::preferences($user)['sms'] || ! InvoiceContacts::reserveSms()) {
                self::queue($user, false, 'decision', $item->event === 'used' ? 'approved' : $item->event, $item->approval_id, ['mail']);

                return 'fallback';
            }
            app(SmsSender::class)->send(InvoiceContacts::phone($user), 'Prokejem - Demande '.$row->id.' : '.match ($item->event) {
                'approved' => 'accordee. Reprenez votre action avant '.self::hour($row).' (Paris).',
                'used' => 'accordee et deja utilisee. Consultez le suivi dans votre espace Pro.',
                'denied' => 'refusee. Consultez votre espace Pro.',
                default => 'autorisation retiree. Consultez votre espace Pro.',
            });
        } else {
            if (! $user->email_verified_at || ! filter_var($user->email, FILTER_VALIDATE_EMAIL)) {
                return 'failed';
            }
            $details = [];
            if ($item->admin && $row) {
                $summary = OperationApproval::describe($row)->details;
                $details = array_intersect_key($summary, array_flip(['Entreprise', 'Référence', 'Montant'])) + [
                    'Coût estimé pour Prokejem' => number_format($row->estimated_cents / 100, 2, ',', ' ').' € HT',
                ];
            }
            Mail::to($user->email)->send(new InvoiceDecisionMail($signal, $details));
        }

        return 'sent';
    }

    private static function hour(object $row): string
    {
        return \Illuminate\Support\Carbon::parse($row->expires_at)->timezone('Europe/Paris')->format('d/m à H:i');
    }

    private static function message(object $item, ?object $row): array
    {
        $ref = $row ? ' · demande n° '.$row->id : '';
        $action = $row ? OperationApproval::ACTIONS[$row->action][0] : self::GROUPS[$item->kind];
        $url = $item->admin
            ? ($row ? route('admin.einvoices.approvals', ['ticket' => $row->id, 'history' => $row->state === 'pending' ? 0 : 1])
                : route('admin.einvoices').match ($item->event) {
                    'access' => '#candidatures', 'verified' => '#pilotes', 'incident' => '#incidents', 'cost' => '#cost-alerts', default => '',
                })
            : route('pro.einvoices.partner.index').'#validation-'.$row->id;
        [$title, $message] = match ($item->event) {
            'approved' => ['Accord obtenu', 'Reprenez la même action avant le '.self::hour($row).' (Paris). Rien ne part automatiquement.'],
            'used' => ['Accord obtenu', 'Vous avez déjà utilisé cet accord. Consultez le résultat dans votre espace professionnel.'],
            'resume' => ['Votre accord expire bientôt', 'Reprenez votre action avant le '.self::hour($row).' (Paris).'],
            'denied' => ['Demande refusée', 'Votre opération n’a pas été autorisée. Consultez votre espace professionnel.'],
            'withdrawn' => ['Autorisation retirée', 'Cette demande n’est plus utilisable. Consultez votre espace professionnel.'],
            'failed' => ['Opération interrompue', 'Vérifiez le résultat et les frais avant toute reprise.'],
            'cost' => ['Suivi des frais SUPER PDP', 'Vérifiez les frais et les raccordements signalés dans votre tableau de bord.'],
            'limit' => ['Plafond quotidien atteint', 'La validation individuelle s’applique aux prochains envois de cet établissement.'],
            'incident' => ['Facturation à contrôler', 'Vérifiez les incidents dans votre tableau de bord.'],
            'unusual' => ['Activité inhabituelle', 'Plusieurs échecs rapprochés ont été constatés. Vérifiez le journal des opérations.'],
            'direct' => ['Dépôt direct effectué', 'Consultez la réponse de la plateforme dans le dossier.'],
            'private' => ['Demande de production contrôlée', 'Vérifiez les autorisations demandées par l’espace privé.'],
            'access' => ['Accès demandé', 'Une entreprise souhaite activer la facturation électronique. Vérifiez son dossier.'],
            'verified' => ['Entreprise vérifiée', 'Examinez la connexion et choisissez les autorisations d’envoi et de réception.'],
            'remind720' => ['Dernier rappel avant expiration', 'Cette opération attend toujours votre décision.'],
            'remind30', 'remind120' => ['Rappel de validation', 'Une opération attend votre décision dans Prokejem.'],
            default => ['Validation demandée', 'Consultez les données et le coût avant de prendre votre décision. La demande expire le '.self::hour($row).' (Paris).'],
        };

        return ['type' => 'electronic_invoice', 'icon' => 'fas fa-file-invoice', 'color' => '#4f46e5',
            'title' => $title.$ref, 'message' => $action.'. '.$message, 'action_url' => $url];
    }
}
