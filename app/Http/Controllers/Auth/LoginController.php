<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Mail\EmailVerificationCode;
use App\Models\Setting;
use App\Models\User;
use App\Support\AccountSecurityActivity;
use App\Support\DemandPublicationContinuation;
use App\Support\UserLoginHistory;
use Illuminate\Foundation\Auth\AuthenticatesUsers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class LoginController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Login Controller
    |--------------------------------------------------------------------------
    |
    | This controller handles authenticating users for the application and
    | redirecting them to your home screen. The controller uses a trait
    | to conveniently provide its functionality to your applications.
    |
    */

    use AuthenticatesUsers {
        sendLoginResponse as protected memberLoginResponse;
    }

    /**
     * Where to redirect users after login.
     *
     * @var string
     */
    protected $redirectTo = '/feed';

    /**
     * Determine the redirect path after login.
     * All users go to the feed page.
     */
    protected function redirectTo()
    {
        return route('feed');
    }

    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct()
    {
        $this->middleware('guest')->except('logout');
        $this->middleware('auth')->only('logout');
    }

    /**
     * Validate the user login request (with reCAPTCHA).
     */
    protected function validateLogin(Request $request)
    {
        $usernameRules = ['required', 'string'];

        if ($this->username() === 'email') {
            $usernameRules[] = 'email';
        }

        $rules = [
            $this->username() => $usernameRules,
            'password' => ['required', 'string'],
        ];

        $request->validate($rules, [
            $this->username().'.required' => 'L\'adresse e-mail est obligatoire.',
            $this->username().'.email' => 'Veuillez saisir une adresse e-mail valide.',
            'password.required' => 'Le mot de passe est obligatoire.',
        ]);
    }

    protected function attemptLogin(Request $request)
    {
        foreach ($this->pressureKeys($request) as $key => $limit) {
            if (RateLimiter::tooManyAttempts($key, $limit)) {
                AccountSecurityActivity::record('login', 'password', 'limited', email: $request->input('email'));
                throw ValidationException::withMessages([
                    'email' => ['Trop de tentatives de connexion. Réessayez dans '.RateLimiter::availableIn($key).' secondes.'],
                ])->status(429);
            }
        }
        // Validate the principal without creating a session or raising a Login event prematurely.
        if (strcasecmp(trim($request->input('email')), (string) config('admin.principal_admin.email')) === 0) {
            $guard = $this->guard();
            if (! $guard->validate($this->credentials($request))) {
                return false;
            }
            if (\App\Services\PrincipalFactor::appliesTo($guard->getLastAttempted())) {
                $request->attributes->set('principal.candidate', $guard->getLastAttempted());

                return true;
            }
        }
        // Persistent login must not undo the inactivity policy (SessionInactivity::TIMEOUT_SECONDS).
        return $this->guard()->attempt($this->credentials($request), false);
    }

    protected function sendLoginResponse(Request $request)
    {
        if ($owner = $request->attributes->get('principal.candidate')) {
            $this->clearLoginAttempts($request);

            return \App\Services\PrincipalFactor::begin($request, $owner, 'password');
        }

        return $this->memberLoginResponse($request);
    }

    private function pressureKeys(Request $request): array
    {
        $email = mb_strtolower(trim($request->input('email')));
        $ip = \App\Services\PrincipalDevices::ip($request);

        return [
            'auth:account:'.hash_hmac('sha256', $email, config('app.key')) => 12,
            'auth:source:'.hash_hmac('sha256', $ip, config('app.key')) => 24,
        ];
    }

    /**
     * Limite de tentatives anti brute-force.
     */
    public function maxAttempts()
    {
        return 5;
    }

    /**
     * Fenêtre de blocage en minutes.
     */
    public function decayMinutes()
    {
        return 5;
    }

    /**
     * Message d'erreur de connexion en français.
     */
    protected function sendFailedLoginResponse(Request $request)
    {
        foreach (array_keys($this->pressureKeys($request)) as $key) {
            RateLimiter::hit($key, 120);
        }
        AccountSecurityActivity::record('login', 'password', 'invalid', email: $request->input('email'));
        throw ValidationException::withMessages([
            $this->username() => ['Identifiants incorrects. Vérifiez votre e-mail et votre mot de passe.'],
        ]);
    }

    /**
     * Message de verrouillage anti brute-force en français.
     */
    protected function sendLockoutResponse(Request $request)
    {
        AccountSecurityActivity::record('login', 'password', 'limited', email: $request->input('email'));
        $seconds = RateLimiter::availableIn($this->throttleKey($request));
        $minutes = (int) ceil($seconds / 60);

        throw ValidationException::withMessages([
            $this->username() => ["Trop de tentatives de connexion. Réessayez dans {$minutes} minute(s)."],
        ])->status(429);
    }

    /**
     * After authentication, check if email is verified.
     * If not: logout, generate a new code, send it, and redirect to verification page.
     */
    protected function authenticated(Request $request, $user)
    {
        try {
            // Check if email verification is enabled in admin settings
            $verificationEnabled = false; // Default to false for safety
            try {
                $verificationEnabled = Setting::get('email_verification_enabled', '1') === '1';
            } catch (\Throwable $e) {
                Log::warning('Could not read email_verification_enabled setting on login', [
                    'error' => $e->getMessage(),
                ]);
            }

            if ($verificationEnabled && is_null($user->email_verified_at)) {
                AccountSecurityActivity::record('login', 'password', 'pending', $user->id);
                $resumeDemand = $request->session()->get(DemandPublicationContinuation::SESSION_KEY, false);
                $resumeProvider = $request->session()->get(DemandPublicationContinuation::PROVIDER_SESSION_KEY, false);
                $contactAd = $request->session()->get(DemandPublicationContinuation::AD_SESSION_KEY);
                $contactProfile = $request->session()->get(DemandPublicationContinuation::PROFILE_SESSION_KEY);
                $resumeSituation = $request->session()->get(DemandPublicationContinuation::SITUATION_SESSION_KEY);
                $resumeSkills = $request->session()->get(DemandPublicationContinuation::SKILLS_SESSION_KEY, false);
                $resumeDocument = $request->session()->get(\App\Models\ToolDocument::RESUME);
                try {
                    $this->guard()->logout();
                    $request->session()->invalidate();
                    $request->session()->regenerateToken();
                } catch (\Throwable $e) {
                    Log::warning('Session invalidation failed on login verification', [
                        'user_id' => $user->id,
                        'error' => $e->getMessage(),
                    ]);
                }

                $request->session()->forget([
                    DemandPublicationContinuation::SESSION_KEY,
                    DemandPublicationContinuation::PROVIDER_SESSION_KEY,
                    DemandPublicationContinuation::AD_SESSION_KEY,
                    DemandPublicationContinuation::PROFILE_SESSION_KEY,
                    DemandPublicationContinuation::SITUATION_SESSION_KEY,
                    DemandPublicationContinuation::SKILLS_SESSION_KEY,
                ]);
                if ($resumeDocument) {
                    $request->session()->put(\App\Models\ToolDocument::RESUME, $resumeDocument);
                } elseif ($resumeProvider) {
                    $request->session()->put(DemandPublicationContinuation::PROVIDER_SESSION_KEY, true);
                } elseif ($resumeDemand) {
                    $request->session()->put(DemandPublicationContinuation::SESSION_KEY, true);
                    if (DemandPublicationContinuation::validSituation($resumeSituation) !== null) {
                        $request->session()->put(DemandPublicationContinuation::SITUATION_SESSION_KEY, $resumeSituation);
                    }
                } elseif (is_int($contactAd)) {
                    $request->session()->put(DemandPublicationContinuation::AD_SESSION_KEY, $contactAd);
                } elseif (is_int($contactProfile)) {
                    $request->session()->put(DemandPublicationContinuation::PROFILE_SESSION_KEY, $contactProfile);
                } elseif ($resumeSkills) {
                    $request->session()->put(DemandPublicationContinuation::SKILLS_SESSION_KEY, true);
                }
                $request->session()->put(EmailVerificationCodeController::PENDING_USER_SESSION_KEY, $user->id);

                // Generate a fresh verification code
                $code = str_pad(random_int(0, 999999), 6, '0', STR_PAD_LEFT);
                $user->email_verification_code = Hash::make($code);
                $user->email_verification_code_expires_at = now()->addMinutes(15);
                $user->save();

                $emailSent = false;
                try {
                    Log::info('Sending verification code email on login', [
                        'user_id' => $user->id,
                        'email' => $user->email,
                        'mail_driver' => config('mail.default'),
                    ]);
                    Mail::to($user->email)->send(new EmailVerificationCode($code, $user->name));
                    $emailSent = true;
                    Log::info('Verification code email sent on login', ['email' => $user->email]);
                } catch (\Throwable $e) {
                    Log::error('Verification code email failed on login', [
                        'user_id' => $user->id,
                        'email' => $user->email,
                        'exception_class' => get_class($e),
                        'exception_message' => $e->getMessage(),
                        'exception_trace' => $e->getTraceAsString(),
                    ]);
                }

                if ($emailSent) {
                    return redirect()->route('verification.code.show', ['email' => $user->email])
                        ->with('error', 'Veuillez d\'abord vérifier votre adresse e-mail. Un nouveau code vous a été envoyé.');
                }

                // Keep the account unverified. The verification screen lets the
                // user resend the code or safely correct a mistyped address.
                Log::warning('Email send failed on login, keeping user unverified', [
                    'user_id' => $user->id,
                ]);

                return redirect()->route('verification.code.show', ['email' => $user->email])
                    ->with('warning', 'L’envoi du code a échoué. Vous pouvez corriger votre adresse ou demander un nouvel envoi.');
            }
        } catch (\Throwable $e) {
            Log::error('Login post-authentication failed, redirecting to feed anyway', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
                'exception' => get_class($e),
            ]);
        }

        if ($this->guard()->check()) {
            if (\App\Services\PrincipalFactor::appliesTo($user)) {
                return \App\Services\PrincipalFactor::begin($request, $user, 'password');
            }
            UserLoginHistory::record($user, 'password');
        }

        // Conserver le feed par défaut, sauf reprise explicite d'une demande.
        return redirect()->to(DemandPublicationContinuation::destination($request));
    }
}
