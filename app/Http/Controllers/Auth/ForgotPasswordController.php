<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\PasswordResetSms;
use App\Support\AccountSecurityActivity;
use Illuminate\Foundation\Auth\SendsPasswordResetEmails;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;

class ForgotPasswordController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Password Reset Controller
    |--------------------------------------------------------------------------
    |
    | This controller is responsible for handling password reset emails and
    | includes a trait which assists in sending these notifications from
    | your application to your users. Feel free to explore this trait.
    |
    */

    use SendsPasswordResetEmails;

    public function sendResetLinkEmail(Request $request)
    {
        $this->validateEmail($request);

        if ($request->input('channel') === 'sms' && PasswordResetSms::enabled()) {
            return $this->sendResetCodeBySms($request, app(PasswordResetSms::class));
        }

        try {
            $response = $this->broker()->sendResetLink(
                $this->credentials($request)
            );
        } catch (\Throwable $exception) {
            AccountSecurityActivity::record('reset_request', 'email', 'failed', email: $request->input('email'));
            Log::error('Password reset email failed to send.', [
                'email' => $request->input('email'),
                'message' => $exception->getMessage(),
            ]);

            return back()
                ->withInput($request->only('email'))
                ->withErrors([
                    'email' => 'Impossible d\'envoyer l\'e-mail de réinitialisation pour le moment. Réessayez dans quelques instants.',
                ]);
        }

        $outcome = match ($response) {
            Password::RESET_LINK_SENT => 'sent',
            Password::RESET_THROTTLED => 'limited',
            Password::INVALID_USER => 'unknown',
            default => 'failed',
        };
        AccountSecurityActivity::record('reset_request', 'email', $outcome, email: $request->input('email'));

        return $response == Password::RESET_LINK_SENT
            ? $this->sendResetLinkResponse($request, $response)
            : $this->sendResetLinkFailedResponse($request, $response);
    }

    /**
     * Confirmation d'envoi.
     *
     * Laravel ne renvoie que le message de statut. On y ajoute l'adresse
     * saisie afin que la page puisse l'afficher : c'est ce qui permet a
     * l'utilisateur de reperer immediatement une faute de frappe, cause la
     * plus frequente d'un e-mail « jamais recu ».
     *
     * L'adresse affichee est celle que l'utilisateur vient de taper, jamais
     * une donnee tiree de la base : cela ne revele donc pas si un compte
     * existe. Blade l'echappe a l'affichage.
     */
    protected function sendResetLinkResponse(Request $request, $response)
    {
        return back()->with([
            'status' => trans($response),
            'reset_link_email' => $request->input('email'),
        ]);
    }

    /**
     * Choix « par SMS » : un code part vers le numéro du compte, puis le membre
     * le saisit sur la page suivante (PasswordSmsController).
     */
    private function sendResetCodeBySms(Request $request, PasswordResetSms $sms)
    {
        $user = $this->broker()->getUser($this->credentials($request));
        $failure = fn (string $message) => back()->withInput($request->only('email', 'channel'))->withErrors(['email' => $message]);

        if (! $user instanceof User) {
            AccountSecurityActivity::record('reset_request', 'sms', 'unknown');
            return $failure(trans(Password::INVALID_USER));
        }

        $result = $sms->send($user);
        AccountSecurityActivity::record('reset_request', 'sms', $result === 'limit' ? 'limited' : $result, $user->id);

        return match ($result) {
            'sent', 'wait' => tap(redirect()->route('password.sms.show'), fn () => $request->session()->put(PasswordSmsController::SESSION_KEY, $user->id)),
            'no_phone' => $failure('Aucun numéro de mobile n’est enregistré sur ce compte. Recevez plutôt le lien par e-mail.'),
            'limit' => $failure('Trop de codes ont été envoyés par SMS aujourd’hui pour ce compte. Recevez le lien par e-mail ou réessayez demain.'),
            default => $failure('Le SMS n’a pas pu être envoyé. Réessayez dans quelques instants ou recevez le lien par e-mail.'),
        };
    }
}
