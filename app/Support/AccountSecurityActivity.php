<?php

namespace App\Support;

use App\Http\Controllers\Auth\PasswordSmsController;
use App\Models\User;
use App\Services\PasswordResetSms;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

final class AccountSecurityActivity
{
    public const RECOVERY_ACTIONS = ['reset_request', 'sms_check', 'reset'];

    public const ACTIONS = [
        'login' => 'Connexion',
        'signup' => 'Inscription', 'logout' => 'Déconnexion volontaire',
        'reset_request' => 'Demande de réinitialisation',
        'sms_check' => 'Vérification du code SMS',
        'reset' => 'Réinitialisation du mot de passe',
        'change' => 'Changement depuis les paramètres',
    ];

    public const METHODS = [
        'passkey' => 'Clé d’accès',
        'password' => 'E-mail et mot de passe', 'google' => 'Google',
        'email' => 'E-mail', 'sms' => 'SMS', 'link' => 'Lien de réinitialisation', 'session' => 'Session du membre',
        'reset_email' => 'Après réinitialisation par e-mail', 'reset_sms' => 'Après réinitialisation par SMS',
        'reset_link' => 'Après réinitialisation par lien',
    ];

    public const OUTCOMES = [
        'success' => 'Effectué', 'sent' => 'Envoyé', 'invalid' => 'Refusé', 'incomplete' => 'Saisie invalide',
        'unknown' => 'Compte introuvable', 'limited' => 'Limite atteinte',
        'pending' => 'Vérification requise', 'wait' => 'Délai de renvoi en cours',
        'expired' => 'Expiré', 'no_phone' => 'Numéro indisponible', 'failed' => 'Échec',
        'cancelled' => 'Annulée ou refusée', 'state_mismatch' => 'Retour non validé',
        'missing_email' => 'E-mail indisponible', 'provider_error' => 'Erreur Google',
    ];

    public const GOOGLE_REASONS = [
        'expired' => 'Session expirée, déjà utilisée ou introuvable au retour de Google.',
        'state_mismatch' => 'Le retour de Google ne correspond pas à la demande en cours. Connexion interrompue.',
        'cancelled' => 'Autorisation annulée ou refusée chez Google.',
        'missing_email' => 'Google n’a pas fourni l’adresse e-mail nécessaire à la connexion.',
        'provider_error' => 'Google a renvoyé une erreur pendant l’autorisation.',
        'failed' => 'Erreur technique pendant la connexion Google.',
        'invalid' => 'Création ou réactivation du compte refusée.',
    ];

    public const VISITS = [
        'google_return' => 'Retour Google sans demande de connexion',
        'google_start' => 'Ouverture de la connexion Google',
        'login_page' => 'Page de connexion',
        'signup_page' => 'Page d’inscription',
        'tools' => 'Prokejem Outils',
        'public_page' => 'Autres pages publiques',
    ];

    /** Group only equivalent visits. No IP, query string or full user agent is stored. */
    public static function visit(string $area, string $agent): void
    {
        if (! isset(self::VISITS[$area], AutomatedTraffic::LABELS[$agent])) {
            return;
        }
        try {
            $now = now('UTC');
            $path = RobotPage::path(request());
            $origin = $agent === 'internal' ? 'internal' : RobotOrigins::check($agent, request());
            $bucket = hash('sha256', implode('|', [$now->format('YmdHi'), $agent, $area, $origin, $path]));
            $inserted = DB::table('account_security_events')->insertOrIgnore([
                'visit_bucket' => $bucket, 'agent_key' => $agent, 'action' => 'exploration',
                'public_path' => $path, 'origin_state' => $origin,
                'method' => $area, 'outcome' => 'visit', 'occurred_at' => $now,
            ]);
            if (! $inserted) {
                DB::table('account_security_events')->where('visit_bucket', $bucket)
                    ->increment('hit_count', 1, ['occurred_at' => $now]);
            }
        } catch (\Throwable $error) {
            report($error);
        }
    }

    public static function record(string $action, string $method, string $outcome, ?int $userId = null, mixed $email = null): void
    {
        try {
            if ($action === 'login') {
                request()->attributes->set(\App\Services\TrafficIncidentJournal::LOGIN, $outcome);
            }
            $validEmail = is_string($email) && strlen($email) <= 254
                && Validator::make(['email' => $email], ['email' => 'required|email'])->passes();
            if ($userId === null && $validEmail) {
                $userId = User::where('email', $email)->value('id');
            }
            // Keep the address used at the time of the refusal, even if the profile changes.
            $recordEmail = $validEmail && $action === 'login' && in_array($outcome, ['invalid', 'limited'], true);
            // A user agent must never hide an actual authentication or exempt
            // a rejected credential from the security alerts.
            $agent = $action === 'login' && ! in_array($outcome, ['success', 'pending'], true)
                ? AutomatedTraffic::forRequest(request()) : null;
            DB::table('account_security_events')->insert([
                'user_id' => $userId, 'action' => $action, 'method' => $method,
                'agent_key' => $agent,
                ...($agent ? ['public_path' => RobotPage::path(request()), 'origin_state' => RobotOrigins::check($agent, request())] : []),
                'attempted_email' => $recordEmail ? Crypt::encryptString($email) : null,
                'outcome' => $outcome, 'occurred_at' => now('UTC'),
            ]);
        } catch (\Throwable $error) {
            report($error);
        }
    }

    // Called for a submission stopped before credential, delivery or code checks.
    public static function recordStoppedRequest(Request $request, string $outcome): void
    {
        $action = match ($request->route()?->getName()) {
            'login.attempt' => 'login',
            'password.email', 'password.sms.resend' => 'reset_request',
            'password.sms.verify' => 'sms_check',
            'password.update' => 'reset',
            'settings.password' => 'change',
            default => null,
        };
        if ($action === null) {
            return;
        }
        $method = match ($action) {
            'login', 'change' => 'password',
            'reset' => self::resetMethod($request, false),
            'reset_request' => $request->routeIs('password.sms.resend') ||
                ($request->input('channel') === 'sms' && PasswordResetSms::enabled()) ? 'sms' : 'email',
            default => 'sms',
        };
        if ($request->routeIs('password.sms.*')) {
            self::record($action, $method, $outcome, $request->session()->get(PasswordSmsController::SESSION_KEY));
        } elseif ($action === 'change') {
            self::record($action, $method, $outcome, $request->user()?->id);
        } else {
            self::record($action, $method, $outcome, email: $request->input('email'));
        }
    }

    // The SMS flow issues the same broker token as the e-mail flow. Remember only
    // its digest for the token lifetime so the channel survives a change of device.
    public static function markSmsToken(string $token): void
    {
        try {
            Cache::put('reset-via-sms:'.hash('sha256', $token), true, now()->addMinutes(config('auth.passwords.users.expire')));
        } catch (\Throwable $error) {
            report($error);
        }
    }

    public static function resetMethod(Request $request, bool $valid): string
    {
        $token = $request->input('token');
        try {
            if (is_string($token) && Cache::has('reset-via-sms:'.hash('sha256', $token))) {
                return 'sms';
            }
        } catch (\Throwable $error) {
            report($error);
            return 'link';
        }

        return $valid ? 'email' : 'link';
    }
}
