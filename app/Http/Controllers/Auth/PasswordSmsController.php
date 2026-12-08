<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\PasswordResetSms;
use App\Support\AccountSecurityActivity;
use App\Support\PhoneNumber;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;

/**
 * Deuxième étape du mot de passe oublié « par SMS » : saisir le code reçu,
 * ou en redemander un (une minute après le précédent). Un code juste ouvre
 * la page habituelle de choix du nouveau mot de passe.
 */
class PasswordSmsController extends Controller
{
    /** Compte dont le code est attendu, posé par ForgotPasswordController. */
    public const SESSION_KEY = 'password_sms_user';

    public function __construct(private PasswordResetSms $sms) {}

    public function show(Request $request)
    {
        $user = $this->pendingUser($request);
        if (! $user || ! PasswordResetSms::enabled() || ! ($recipient = $this->sms->recipientFor($user))) {
            return redirect()->route('password.request');
        }

        return view('auth.passwords.sms', [
            'lastDigits' => PhoneNumber::lastDigits($recipient),
            'secondsBeforeResend' => $this->sms->secondsBeforeResend($user),
        ]);
    }

    public function verify(Request $request)
    {
        $user = $this->pendingUser($request);
        if (! $user) {
            AccountSecurityActivity::record('sms_check', 'sms', 'expired');
            return redirect()->route('password.request');
        }

        $request->validate(
            ['code' => ['required', 'regex:/^\s*\d{6}\s*$/']],
            ['code.required' => 'Saisissez le code reçu par SMS.', 'code.regex' => 'Le code contient six chiffres.']
        );

        $result = $this->sms->verify($user, trim((string) $request->input('code')));
        $outcome = match ($result) {
            'ok' => 'success', 'blocked' => 'limited', default => $result,
        };
        AccountSecurityActivity::record('sms_check', 'sms', $outcome, $user->id);
        if ($result === 'ok') {
            $request->session()->forget(self::SESSION_KEY);

            $token = Password::broker()->createToken($user);
            AccountSecurityActivity::markSmsToken($token);
            return redirect()->route('password.reset', [
                'token' => $token,
                'email' => $user->email,
            ]);
        }

        $left = $this->sms->attemptsLeft($user);

        return back()->withErrors(['code' => match ($result) {
            'invalid' => 'Code incorrect. Il vous reste '.$left.' '.($left > 1 ? 'essais' : 'essai').'.',
            'blocked' => 'Trop d’essais avec ce code. Demandez-en un nouveau.',
            default => 'Ce code a expiré. Demandez-en un nouveau.',
        }]);
    }

    public function resend(Request $request)
    {
        $user = $this->pendingUser($request);
        if (! $user || ! PasswordResetSms::enabled()) {
            AccountSecurityActivity::record('reset_request', 'sms', 'failed', $user?->id);
            return redirect()->route('password.request');
        }

        $result = $this->sms->send($user);
        AccountSecurityActivity::record('reset_request', 'sms', $result === 'limit' ? 'limited' : $result, $user->id);

        return match ($result) {
            'sent' => back()->with('status', 'Un nouveau code vient de vous être envoyé.'),
            'wait' => back()->withErrors(['code' => 'Patientez encore '.$this->sms->secondsBeforeResend($user).' secondes avant de demander un nouveau code.']),
            'limit' => back()->withErrors(['code' => 'Trop de codes ont été envoyés aujourd’hui pour ce compte. Recevez plutôt le lien par e-mail.']),
            default => back()->withErrors(['code' => 'Le SMS n’a pas pu être envoyé. Réessayez dans quelques instants.']),
        };
    }

    private function pendingUser(Request $request): ?User
    {
        $id = $request->session()->get(self::SESSION_KEY);

        return $id ? User::find($id) : null;
    }
}
