<?php

namespace App\Services;

use App\Mail\PrincipalNoticeMail;
use App\Models\User;
use Illuminate\Http\Request;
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
        'push_added' => ['Notifications de sécurité activées sur un appareil', 'Notifications activees'],
        'push_removed' => ['Notifications de sécurité retirées sur un appareil', 'Notifications retirees'],
        'key_removed' => ['Clé d’accès retirée et sessions fermées', 'Cle d acces retiree et sessions fermees'],
        'login' => ['Connexion administrateur à vérifier', 'Connexion admin a verifier'],
        'recognized_ip' => ['Nouvelle adresse IP sur un appareil reconnu', 'Nouvelle IP sur un appareil reconnu'],
        'password_seen' => ['Mot de passe accepté, vérification supplémentaire demandée', 'Mot de passe admin valide, acces a confirmer'],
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

    private static function passwordWindow(User $actor, Request $request, string $browser): string
    {
        return 'principal:password-seen:'.$actor->id.':'.hash_hmac('sha256',
            PrincipalDevices::ip($request).'|'.$browser, config('app.key'));
    }

    public static function passwordAccepted(User $actor, Request $request): ?string
    {
        $info = PrincipalDevices::context($request);
        if (! Cache::store('database')->add(self::passwordWindow($actor, $request, $info['browser']), true, 300)) {
            return null;
        }

        return self::record($actor, 'password_seen', $info + ['reasons' => [
            'Le mot de passe est correct. À cette étape, la vérification supplémentaire bloque encore l’accès.',
            'Si vous n’êtes pas à l’origine de cette tentative, protégez votre compte immédiatement.',
        ]]);
    }

    /** A successful second factor before the next dispatch needs just one email and SMS. */
    public static function combine(User $actor, ?string $warning, Request $request, string $browser): void
    {
        // Never silence the next visitor behind the same NAT after a successful sign-in.
        Cache::store('database')->forget(self::passwordWindow($actor, $request, $browser));
        if (! $warning) {
            return;
        }
        DB::table('principal_notices')->where('id', $warning)->where('user_id', $actor->id)
            ->where('event', 'password_seen')->where('mail_status', 'pending')->where('attempts', 0)
            ->whereIn('sms_status', ['pending', 'off'])->where('due_at', '<=', now('UTC'))->update([
                'mail_status' => 'combined',
                'sms_status' => DB::raw("CASE WHEN sms_status = 'pending' THEN 'combined' ELSE sms_status END"),
                'push_status' => DB::raw("CASE WHEN push_status = 'pending' THEN 'combined' ELSE push_status END"),
                'payload' => null, 'due_at' => null, 'updated_at' => now('UTC'),
            ]);
    }

    public static function record(User $actor, string $event, array $info = []): ?string
    {
        if (! SecurityAlertContacts::eligible($actor)) {
            return null;
        }
        $panel = SecurityAlertContacts::panel($actor);
        $pushChange = in_array($event, ['push_added', 'push_removed'], true);
        $phone = ! $pushChange && $panel['verified'] && $panel['mode'] !== 'mail' ? SecurityAlertContacts::phone($actor) : null;
        $now = now('UTC');
        $id = (string) Str::uuid();
        $push = $pushChange ? 'off' : SecurityPush::initialStatus($actor->id);
        DB::table('principal_notices')->insert([
            'id' => $id, 'user_id' => $actor->id, 'event' => $event,
            'push_status' => $push,
            'payload' => Crypt::encryptString(json_encode([$actor->email, $phone, $info], JSON_THROW_ON_ERROR)),
            'sms_status' => $phone ? 'pending' : 'off', 'due_at' => $now,
            'created_at' => $now, 'updated_at' => $now,
        ]);

        if ($push === 'pending') {
            SecurityPush::afterResponse($actor->id, $id);
        }

        return $id;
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
        DB::table('principal_notices')->whereRaw('COALESCE(sms_attempted_at, created_at) < ?', [$now->copy()->subHours(48)])->delete();
        DB::table('principal_devices')->where('updated_at', '<', $now->copy()->subDays(31))
            ->whereNotIn('id', DB::table('principal_push_devices')->select('device_id'))
            ->whereNotIn('id', DB::table('principal_sessions')->whereNull('closed_at')
                ->where('last_seen_at', '>', $now->copy()->subSeconds(SessionInactivity::TIMEOUT_SECONDS))->select('device_id'))->delete();
        DB::table('principal_sessions')->where('last_seen_at', '<', $now->copy()->subDays(2))->delete();
        foreach (DB::table('principal_notices')->where('user_id', $actor->id)
            ->where('due_at', '<=', $now)
            ->orderByRaw("CASE WHEN event IN ('login', 'blocked', 'disabled', 'password') THEN 0 WHEN event = 'password_seen' THEN 1 ELSE 2 END")
            ->orderBy('due_at')->limit(6)->get() as $row) {
            $update = DB::table('principal_notices')->where('id', $row->id);
            // Claim before reading the payload, so a concurrent confirmation cannot also merge this alert.
            if (! (clone $update)->where('due_at', '<=', $now)->update(['due_at' => $now->copy()->addMinutes(5)])) {
                continue;
            }
            [$email, $phone, $info] = json_decode(Crypt::decryptString($row->payload), true, flags: JSON_THROW_ON_ERROR);
            [$title, $short] = self::MESSAGES[$row->event];
            $date = Carbon::parse($row->created_at, 'UTC')->timezone('Indian/Mayotte');
            $time = $date->format('d/m/Y à H:i');
            $sms = $row->sms_status === 'sending' ? 'uncertain' : $row->sms_status;
            $mail = $row->mail_status === 'sending' ? 'uncertain' : $row->mail_status;
            if ($sms === 'pending') {
                $sms = SecurityAlertDelivery::smsHold($actor->id, $row->event) ?? 'off';
                if ($phone && SmsSender::enabled() && $sms === 'off') {
                    $update->update(['sms_status' => 'sending', 'sms_attempted_at' => now('UTC')]);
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
