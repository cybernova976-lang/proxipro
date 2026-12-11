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
    ];

    public static function record(string $action, string $method, string $outcome, ?int $userId = null, mixed $email = null): void
    {
        try {
            $validEmail = is_string($email) && strlen($email) <= 254
                && Validator::make(['email' => $email], ['email' => 'required|email'])->passes();
            if ($userId === null && $validEmail) {
                $userId = User::where('email', $email)->value('id');
            }
            // Keep the address used at the time of the refusal, even if the profile changes.
            $recordEmail = $validEmail && $action === 'login' && in_array($outcome, ['invalid', 'limited'], true);
            DB::table('account_security_events')->insert([
                'user_id' => $userId, 'action' => $action, 'method' => $method,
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
