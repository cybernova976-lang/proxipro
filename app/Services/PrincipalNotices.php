<?php

namespace App\Services;

use App\Mail\PrincipalNoticeMail;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Throwable;

/** Immutable recipient snapshot, taken before any change to security settings. */
final class PrincipalNotices
{
    public const MESSAGES = [
        'smart_on' => ['Protection intelligente activée', 'Protection intelligente activee'],
        'smart_off' => ['Vérification à chaque connexion activée', 'Verification a chaque connexion activee'],
        'key_added' => ['Nouvelle clé d’accès enregistrée', 'Nouvelle cle d acces ajoutee'],
        'key_removed' => ['Clé d’accès retirée et sessions fermées', 'Cle d acces retiree et sessions fermees'],
        'login' => ['Connexion administrateur à vérifier', 'Connexion admin a verifier'],
        'attempt' => ['Tentative de connexion avec un second facteur refusé', 'Code de securite admin refuse'],
        'session' => ['Session fermée sur un navigateur non reconnu', 'Session admin interrompue'],
        'alert_change' => ['Demande de modification des alertes de sécurité', 'Demande de modification des alertes'],
        'contact' => ['Demande de modification des coordonnées', 'Demande de changement des coordonnees'],
        'password' => ['Modification du mot de passe administrateur', 'Modification du mot de passe admin'],
        'factor' => ['Double authentification configurée', 'Double authentification configuree'],
        'disabled' => ['Double authentification désactivée et sessions fermées', 'Double authentification desactivee'],
        'disable_request' => ['Tentative de désactivation de la double authentification', 'Demande de retrait de la double authentification'],
        'recovery' => ['Nouveaux codes de secours créés', 'Nouveaux codes de secours'],
        'blocked' => ['Toutes les sessions ont été fermées par mesure de sécurité', 'Sessions fermees par securite'],
        'attack' => ['Pic de requêtes bloquées sur Prokejem', 'Pic de requetes bloquees'],
    ];

    public static function record(User $actor, string $event, array $info = []): void
    {
        if (! SecurityAlertContacts::eligible($actor)) {
            return;
        }
        $panel = SecurityAlertContacts::panel($actor);
        $phone = $panel['verified'] && $panel['mode'] !== 'mail' ? SecurityAlertContacts::phone($actor) : null;
        $now = now('UTC');
        DB::table('principal_notices')->insert([
            'id' => (string) Str::uuid(), 'user_id' => $actor->id, 'event' => $event,
            'payload' => Crypt::encryptString(json_encode([$actor->email, $phone, $info], JSON_THROW_ON_ERROR)),
            'sms_status' => $phone ? 'pending' : 'off', 'due_at' => $now,
            'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    public static function warn(User $actor, string $event): void
    {
        if (Cache::store('database')->add('principal:warning:'.$actor->id.':'.$event, true, 300)) {
            self::record($actor, $event, PrincipalDevices::context(request()));
        }
    }

    /** Runs with the same dispatch lock and shared SMS quota as the incident monitor. */
    public static function drain(User $actor): void
    {
        $now = now('UTC');
        DB::table('principal_notices')->where('created_at', '<', $now->copy()->subHours(48))->delete();
        DB::table('principal_devices')->where('updated_at', '<', $now->copy()->subDays(31))
            ->whereNotIn('id', DB::table('principal_sessions')->whereNull('closed_at')
                ->where('last_seen_at', '>', $now->copy()->subSeconds(SessionInactivity::TIMEOUT_SECONDS))->select('device_id'))->delete();
        DB::table('principal_sessions')->where('last_seen_at', '<', $now->copy()->subDays(2))->delete();
        foreach (DB::table('principal_notices')->where('user_id', $actor->id)
            ->where('due_at', '<=', $now)->orderBy('due_at')->limit(6)->get() as $row) {
            $update = DB::table('principal_notices')->where('id', $row->id);
            [$email, $phone, $info] = json_decode(Crypt::decryptString($row->payload), true, flags: JSON_THROW_ON_ERROR);
            [$title, $short] = self::MESSAGES[$row->event];
            $date = Carbon::parse($row->created_at, 'UTC')->timezone('Indian/Mayotte');
            $time = $date->format('d/m/Y à H:i');
            $sms = $row->sms_status === 'sending' ? 'uncertain' : $row->sms_status;
            $mail = $row->mail_status === 'sending' ? 'uncertain' : $row->mail_status;
            if ($sms === 'pending') {
                $sms = 'quota';
                if ($phone && SmsSender::enabled() && SecurityAlertDelivery::smsUsed($actor->id) < SecurityAlertDelivery::SMS_LIMIT) {
                    $update->update(['sms_status' => 'sending']);
                    try {
                        app(SmsSender::class)->send($phone, "Prokejem - $short le ".$date->format('d/m H:i').' (Mayotte). Consultez votre e-mail de securite.');
                        $sms = 'sent';
                    } catch (Throwable) {
                        $sms = 'failed';
                    }
                }
            }
            $due = null;
            if ($mail === 'pending') {
                $update->update(['sms_status' => $sms, 'mail_status' => 'sending', 'attempts' => ++$row->attempts]);
                try {
                    if (app()->isProduction() && in_array(config('mail.default'), ['log', 'array'], true)) {
                        throw new \RuntimeException('Messagerie indisponible.');
                    }
                    $url = null;
                    if (! in_array($row->event, ['blocked', 'attack'], true)) {
                        $url = rtrim(config('app.url'), '/').URL::temporarySignedRoute('principal.report',
                            $date->copy()->addHours(24), ['notice' => $row->id], absolute: false);
                    }
                    $sent = Mail::to($email)->send(new PrincipalNoticeMail($title, $time, $info, $url));
                    if (! $sent && app()->isProduction()) {
                        throw new \RuntimeException('Remise non confirmée.');
                    }
                    $mail = 'sent';
                } catch (Throwable) {
                    if ($row->attempts < 3) {
                        $due = now('UTC')->addMinutes($row->attempts === 1 ? 2 : 10);
                    } else {
                        $mail = 'failed';
                    }
                }
            }
            $update->update(['sms_status' => $sms, 'mail_status' => $mail, 'due_at' => $due,
                'updated_at' => now('UTC'), 'payload' => $due ? $row->payload : null]);
        }
    }
}
