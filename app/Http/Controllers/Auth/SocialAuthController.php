<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Controllers\TermsAcceptanceController;
use App\Models\BlockedEmail;
use App\Models\User;
use App\Services\SignupGuard;
use App\Support\AccountSecurityActivity;
use App\Support\AutomatedTraffic;
use App\Support\UserLoginHistory;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;

class SocialAuthController extends Controller
{
    /**
     * Rediriger vers le fournisseur OAuth
     */
    public function redirect($provider)
    {
        // Valider le provider
        if (! in_array($provider, ['google'], true)) {
            return redirect()->route('login')->with('error', 'Fournisseur non supporté.');
        }

        if (! $this->providerIsConfigured($provider)) {
            return redirect()->route('login')->with(
                'error',
                'La connexion avec '.ucfirst($provider).' est temporairement indisponible.'
            );
        }

        return Socialite::driver($provider)->redirect();
    }

    /**
     * Gérer le callback du fournisseur OAuth
     */
    public function callback($provider)
    {
        $request = request();
        $expectedState = $request->session()->get('state');
        try {
            // Valider le provider
            if (! in_array($provider, ['google'], true)) {
                return redirect()->route('login')->with('error', 'Fournisseur non supporté.');
            }

            // Opening the callback URL in another tab must not consume
            // the state of an authorization that is still in progress.
            if ($expectedState !== null && ! $request->hasAny(['state', 'code', 'error'])) {
                throw new \Laravel\Socialite\Two\InvalidStateException;
            }

            // Error responses do not carry a code to exchange. Consume the
            // single-use state before attributing a cancellation to Google.
            // All successful authorizations still go through Socialite.
            if ($request->has('error')) {
                $request->session()->forget('state');
                if (! is_string($expectedState) || $expectedState === '' || $request->input('state') !== $expectedState) {
                    throw new \Laravel\Socialite\Two\InvalidStateException;
                }
                $cancelled = $request->input('error') === 'access_denied';
                AccountSecurityActivity::record('login', 'google', $cancelled ? 'cancelled' : 'provider_error');

                return redirect()->route('login')->with('error', $cancelled
                    ? 'Connexion Google annulée ou refusée. Vous pouvez réessayer ou utiliser votre adresse e-mail.'
                    : 'Google n’a pas pu terminer la connexion. Réessayez ou utilisez votre adresse e-mail.');
            }

            $socialUser = Socialite::driver($provider)->user();
            $socialEmail = $socialUser->getEmail();
            $socialProviderId = $socialUser->getId();

            if (! $socialEmail) {
                AccountSecurityActivity::record('login', 'google', 'missing_email');
                return redirect()->route('login')->with('error', 'Impossible de récupérer votre adresse e-mail depuis '.ucfirst($provider).'. Veuillez vérifier les autorisations de votre compte.');
            }

            $socialEmail = BlockedEmail::normalize($socialEmail);

            // ── 1. Chercher un utilisateur existant par provider_id (inclure les soft-deleted) ──
            $user = User::withTrashed()
                ->where('provider', $provider)
                ->where('provider_id', $socialProviderId)
                ->first();

            if (! $user) {
                // ── 2. Chercher par email (inclure les soft-deleted) ──
                $user = User::withTrashed()
                    ->where('email', $socialEmail)
                    ->first();
            }

            // Une adresse bloquée peut toujours se connecter à un compte actif existant,
            // mais elle ne peut ni recréer ni restaurer un compte supprimé.
            if ((! $user || $user->trashed())
                && (BlockedEmail::isBlocked($socialEmail) || BlockedEmail::isBlocked($user?->email))) {
                AccountSecurityActivity::record('login', 'google', 'invalid', $user?->id, $socialEmail);
                \Log::warning('Blocked email attempted social registration or restoration', [
                    'provider' => $provider,
                    'deleted_user_id' => $user?->id,
                ]);

                return redirect()->route('login')->with(
                    'error',
                    'Cette adresse e-mail n’est pas autorisée à créer ou réactiver un compte. Contactez le support si vous pensez qu’il s’agit d’une erreur.'
                );
            }

            // Do not link or mutate the principal profile before the second factor.
            if (\App\Services\PrincipalFactor::appliesTo($user)) {
                $verified = $socialUser->user['email_verified'] ?? $socialUser->user['verified_email'] ?? false;
                if ($user->trashed() || ! $user->is_active || $socialEmail !== $user->email
                    || ! filter_var($verified, FILTER_VALIDATE_BOOLEAN)
                    || ($user->provider_id && (string) $user->provider_id !== (string) $socialProviderId)) {
                    return redirect()->route('login')->with('error', 'Connexion Google non confirmée. Utilisez votre mot de passe Prokejem.');
                }

                return \App\Services\PrincipalFactor::begin($request, $user, 'google');
            }

            // ── 3. Si l'utilisateur existe mais est soft-deleted → le restaurer ──
            if ($user && $user->trashed()) {
                \Log::info('Restoring soft-deleted user for social auth', [
                    'user_id' => $user->id,
                    'email' => $user->email,
                    'provider' => $provider,
                ]);
                $user->restore();
                $user->update([
                    'provider' => $provider,
                    'provider_id' => $socialProviderId,
                    'avatar' => $this->saveAvatar($socialUser->getAvatar()) ?? $user->avatar,
                    'name' => $socialUser->getName() ?? $user->name,
                ]);
                $user->email_verified_at = $user->email_verified_at ?? now();
                $user->is_active = true;
                $user->save();

                $this->loginWithGoogle($user);

                return $this->continueAfterLogin($user, 'Votre compte a été réactivé et connecté via '.ucfirst($provider).' !', true);
            }

            // ── 4. Utilisateur existant actif ──
            if ($user) {
                // Si le compte n'était pas lié à ce provider, le lier
                if ($user->provider !== $provider || $user->provider_id !== $socialProviderId) {
                    $user->update([
                        'provider' => $provider,
                        'provider_id' => $socialProviderId,
                        // Une photo retirée par le membre n'est jamais remise par le compte social.
                        'avatar' => $user->avatar ?? ($user->avatar_removed_at ? null : $this->saveAvatar($socialUser->getAvatar())),
                    ]);
                } else {
                    // Mettre à jour l'avatar si nécessaire
                    if (! $user->avatar && ! $user->avatar_removed_at && $socialUser->getAvatar()) {
                        $user->update([
                            'avatar' => $this->saveAvatar($socialUser->getAvatar()),
                        ]);
                    }
                }

                $this->loginWithGoogle($user);

                return $this->continueAfterLogin($user, 'Connexion réussie via '.ucfirst($provider).' !', false);
            }

            // ── 5. Nouvel utilisateur → Création du compte ──
            if ($warning = SignupGuard::admit($request, true)) {
                return redirect()->route('login')->with('error', $warning);
            }
            $user = User::create([
                'name' => $socialUser->getName() ?? $socialUser->getNickname() ?? 'Utilisateur',
                'email' => $socialEmail,
                'password' => Hash::make(Str::random(24)),
                'provider' => $provider,
                'provider_id' => $socialProviderId,
                'avatar' => $this->saveAvatar($socialUser->getAvatar()),
            ]);

            // Set protected fields explicitly (not mass-assignable)
            $user->email_verified_at = now(); // Email vérifié par le provider
            $user->is_verified = false;
            $user->is_active = true;
            $user->role = 'user';
            $user->save();

            app(\App\Services\CampaignTracker::class)->recordSignup($user, request());
            AccountSecurityActivity::record('signup', 'google', 'success', $user->id);
            SignupGuard::registered($request, $user);

            // Connecter l'utilisateur, puis lui faire accepter les conditions (aucune case cochée chez Google).
            $this->loginWithGoogle($user);

            return $this->continueAfterLogin($user, 'Bienvenue ! Votre compte a été créé via '.ucfirst($provider).'.', true);

        } catch (\Laravel\Socialite\Two\InvalidStateException $e) {
            if (! $request->hasAny(['state', 'code', 'error'])) {
                AccountSecurityActivity::visit('google_return', AutomatedTraffic::forRequest($request) ?? 'direct');

                return redirect()->route('login');
            }
            $outcome = filled($expectedState) ? 'state_mismatch' : 'expired';
            AccountSecurityActivity::record('login', 'google', $outcome);

            return redirect()->route('login')->with('error', $outcome === 'expired'
                ? 'Votre session a expiré ou a déjà été utilisée. Relancez la connexion Google.'
                : 'Ce retour de Google n’a pas pu être validé. Relancez la connexion depuis cet onglet.');
        } catch (\Exception $e) {
            if (! Auth::check()) {
                AccountSecurityActivity::record('login', 'google', 'failed', isset($user) ? $user?->id : null);
            }
            // Exception messages from the provider can contain credentials.
            \Log::error('Social auth error', ['provider' => $provider, 'exception' => $e::class]);

            return redirect()->route('login')->with('error', 'Erreur de connexion avec '.ucfirst($provider).'. Veuillez réessayer.');
        }
    }

    private function loginWithGoogle(User $user): void
    {
        Auth::login($user, false);
        UserLoginHistory::record($user, 'google');
    }

    /**
     * Reprend là où le membre allait. Un compte Google qui n'a jamais accepté les
     * conditions passe d'abord par la page d'acceptation : le message et la fenêtre
     * d'accueil attendent qu'il ait accepté.
     */
    private function continueAfterLogin(User $user, string $message, bool $welcome)
    {
        $destination = \App\Support\DemandPublicationContinuation::destination(request(), $welcome);

        if ($user->needsInitialTermsAcceptance()) {
            session()->put('url.intended', $destination);
            session()->put(TermsAcceptanceController::AFTER_ACCEPTANCE_KEY, ['success' => $message, 'welcome' => $welcome]);

            return redirect()->route('terms.accept.show');
        }

        if ($welcome) {
            session()->flash('show_provider_welcome', true);
        }

        return redirect()->to($destination)->with('success', $message);
    }

    /**
     * Sauvegarder l'avatar depuis l'URL du provider
     * With security: MIME validation + size limit
     */
    private function saveAvatar($avatarUrl)
    {
        if (! $avatarUrl) {
            return null;
        }

        try {
            // Use HTTP client with timeout and size limit
            $response = \Illuminate\Support\Facades\Http::timeout(10)
                ->withOptions(['stream' => true])
                ->get($avatarUrl);

            if (! $response->successful()) {
                return null;
            }

            $contents = $response->body();

            // Size check: max 2MB
            if (strlen($contents) > 2 * 1024 * 1024) {
                \Log::warning('Social avatar too large, skipping', ['url' => $avatarUrl]);

                return null;
            }

            // MIME type validation
            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $mimeType = $finfo->buffer($contents);
            $allowedMimes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

            if (! in_array($mimeType, $allowedMimes)) {
                \Log::warning('Social avatar invalid MIME type', ['mime' => $mimeType, 'url' => $avatarUrl]);

                return null;
            }

            // Map MIME to extension
            $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];
            $ext = $extensions[$mimeType] ?? 'jpg';

            $filename = 'avatars/'.Str::uuid().'.'.$ext;
            \Storage::disk(config('filesystems.default', 'public'))->put($filename, $contents);

            return $filename;
        } catch (\Exception $e) {
            \Log::warning('Could not save social avatar: '.$e->getMessage());

            return null;
        }
    }

    private function providerIsConfigured(string $provider): bool
    {
        return filled(config("services.{$provider}.client_id"))
            && filled(config("services.{$provider}.client_secret"))
            && filled(config("services.{$provider}.redirect"));
    }
}
