<?php

namespace App\Services;

use App\Models\User;
use App\Support\UserLoginHistory;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use OTPHP\TOTP;

final class PrincipalFactor
{
    private const PENDING = 'principal_challenge';

    public static function appliesTo(?User $user): bool
    {
        return $user?->isPrincipalAdmin() === true;
    }

    public static function enabled(User $user): bool
    {
        return DB::table('principal_factors')->where('user_id', $user->id)->whereNotNull('secret')->exists();
    }

    public static function confirmPassword(User $user, mixed $password): void
    {
        $key = 'principal:reauth:'.$user->id;
        $limiter = new RateLimiter(Cache::store('database'));
        if ($limiter->tooManyAttempts($key, 5) || $limiter->hit($key, 600) > 5) {
            self::fail('Trop d’essais. Attendez '.$limiter->availableIn($key).' secondes.');
        }
        if (! is_string($password) || $password === '' || ! Hash::check($password, $user->getAuthPassword())) {
            self::fail('Confirmez votre mot de passe Prokejem actuel.');
        }
        $limiter->clear($key);
    }

    public static function state(User $user, bool $lock = false): object
    {
        $table = DB::table('principal_factors')->where('user_id', $user->id);
        if (! $table->exists()) {
            DB::table('principal_factors')->insertOrIgnore(['user_id' => $user->id]);
        }

        return $table->when($lock, fn ($query) => $query->lockForUpdate())->sole();
    }

    private static function stamp(User $user, object $state): string
    {
        return hash_hmac('sha256', $user->id.'|'.$user->password.'|'.$state->generation.'|'.(int) $state->smart, config('app.key'));
    }

    public static function begin(Request $request, User $user, string $method, bool $enroll = false, bool $smart = false)
    {
        $tool = $enroll ? null : \App\Support\DemandPublicationContinuation::toolResume($request);
        // The verified first factor identifies the principal. The guest
        // session is destroyed before the normal login event can see it.
        if (! $enroll && self::appliesTo($user)) {
            UsageAnalytics::resolveGuestCounts($request, true);
        }
        if (Auth::check()) {
            Auth::logoutCurrentDevice();
        }
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        abort_unless(SecurityAlertContacts::eligible($user), 403);
        $state = self::state($user);
        if ($state->reset_required) {
            return redirect()->route('password.request')->with('status', 'Compte protégé. Réinitialisez votre mot de passe avant de vous reconnecter.');
        }
        $reason = $warning = null;
        if (! $enroll) {
            [$reason, $warn] = DB::transaction(function () use ($request, $user, $state, $method) {
                $current = self::state($user, true);
                $fresh = $user->fresh();
                abort_unless(SecurityAlertContacts::eligible($fresh) && ! $current->reset_required
                    && hash_equals(self::stamp($user, $state), self::stamp($fresh, $current)), 403);
                abort_if($method === 'passkey' && ! $current->secret, 403);
                $check = PrincipalDevices::inspect($fresh, $request);
                $decision = null;
                if ($current->secret) {
                    $reason = $check->challengeReason();
                    if (! $current->smart) {
                        return ['always', $reason !== null];
                    }
                    if (self::recentFailures($fresh)) {
                        return ['failures', true];
                    }
                    if ($reason !== null) {
                        return [$reason, true];
                    }
                    $decision = $check->ipChanged ? 'ip_changed' : 'recognized';
                }
                // Consume the same locked token we inspected, preserving its original expiry.
                PrincipalDevices::open($fresh, $request, $method, false, $current->generation, reason: $decision, check: $check);

                return [null, false];
            });
            if ($reason === null) {
                self::finish($request, $user, $method);

                return self::afterLogin($request, $tool);
            }
            // A visitor with the correct password may abandon the second step.
            if ($method === 'password' && $warn) {
                $warning = PrincipalNotices::passwordAccepted($user, $request);
            }
        }
        $request->session()->put(self::PENDING, [
            'id' => $user->id, 'method' => $method, 'stamp' => self::stamp($user, $state),
            'warning' => $warning, 'reason' => $reason,
            'tool' => $tool,
            'until' => now()->addMinutes(15)->timestamp, 'nonce' => Str::random(48),
            'smart' => $enroll ? $smart : (bool) $state->smart,
        ]);

        return redirect()->route('principal.challenge');
    }

    public static function afterLogin(Request $request, ?string $tool)
    {
        if ($tool) {
            $request->session()->put(\App\Models\ToolDocument::RESUME, $tool);
            return redirect()->to(\App\Support\DemandPublicationContinuation::destination($request));
        }

        return redirect()->route('admin.dashboard');
    }

    private static function recentFailures(User $user): bool
    {
        $account = hash_hmac('sha256', mb_strtolower(trim($user->email)), config('app.key'));
        $shared = new RateLimiter(Cache::store('database'));

        return app(RateLimiter::class)->attempts('auth:account:'.$account) >= 3
            || $shared->attempts('principal:factor:'.$user->id) > 0
            || $shared->attempts('principal:reauth:'.$user->id) > 0;
    }

    public static function finish(Request $request, User $user, string $method): void
    {
        $access = $request->session()->get(PrincipalDevices::SESSION);
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        Auth::login($user, false);
        $request->session()->put(PrincipalDevices::SESSION, $access);
        UserLoginHistory::record($user, $method);
    }

    public static function pending(Request $request, bool $lock = false): ?array
    {
        $pending = $request->session()->get(self::PENDING);
        if (! $pending || $pending['until'] <= now()->timestamp) {
            return null;
        }
        $user = User::find($pending['id']);
        if (! SecurityAlertContacts::eligible($user)) {
            return null;
        }
        $state = self::state($user, $lock);
        if ($state->reset_required || ! hash_equals(self::stamp($user, $state), $pending['stamp'])) {
            return null;
        }

        return [$user, $state, $pending];
    }

    private static function fail(string $message): never
    {
        throw ValidationException::withMessages(['factor' => $message]);
    }

    public static function sendProof(User $user, array $pending): void
    {
        $cache = Cache::store('database');
        $limiter = new RateLimiter($cache);
        $key = 'principal:setup:'.$user->id;
        if (! $cache->add($key.':wait', true, 90) || $limiter->tooManyAttempts($key, 5)) {
            self::fail('Patientez avant de demander un autre code. Maximum 5 envois par heure.');
        }
        if (app()->isProduction() && in_array(config('mail.default'), ['log', 'array'], true)) {
            self::fail('Le service de messagerie est indisponible.');
        }
        $limiter->hit($key, 3600);
        $pin = (string) random_int(100000, 999999);
        $slot = $key.':'.$pending['nonce'];
        $cache->put($slot, hash_hmac('sha256', $pin, config('app.key')), 600);
        try {
            $sent = Mail::raw("Code de confirmation Prokejem pour associer votre application d’authentification\n\n".$pin."\n\nValable 10 minutes. Ne le partagez pas. Si vous n’êtes pas à l’origine de cette demande, changez votre mot de passe.",
                fn ($message) => $message->to($user->email)->subject('Prokejem · Confirmez votre application de sécurité'));
            if (! $sent && app()->isProduction()) {
                throw new \RuntimeException;
            }
        } catch (\Throwable) {
            $cache->forget($slot);
            self::fail('Envoi non confirmé. Réessayez dans 90 secondes.');
        }
    }

    public static function prove(Request $request, User $user, array $pending): void
    {
        $slot = 'principal:setup:'.$user->id.':'.$pending['nonce'];
        $cache = Cache::store('database');
        $limiter = new RateLimiter($cache);
        $key = 'principal:proof:'.$user->id;
        $input = $request->input('proof');
        if ($limiter->tooManyAttempts($key, 5) || $limiter->hit($key, 600) > 5) {
            self::fail('Trop d’essais. Attendez 10 minutes.');
        }
        if (! is_string($input) || ! preg_match('/^[0-9]{6}$/D', $input)
            || ! hash_equals((string) $cache->get($slot), hash_hmac('sha256', $input, config('app.key')))
            || ! $cache->forget($slot)) {
            self::fail('Code de confirmation expiré ou incorrect.');
        }
        $limiter->clear($key);
        $request->session()->regenerate(true);
        $request->session()->put(self::PENDING.'.setup', Crypt::encryptString(TOTP::generate(secretSize: 20)->getSecret()));
    }

    public static function authenticator(string $encrypted): TOTP
    {
        return TOTP::createFromSecret(Crypt::decryptString($encrypted))
            ->withIssuer('Prokejem')->withLabel('Administration');
    }

    public static function newCodes(User $user): array
    {
        $codes = [];
        for ($i = 0; $i < 10; $i++) {
            $codes[] = implode('-', str_split(strtoupper(bin2hex(random_bytes(10))), 5));
        }
        DB::table('principal_factors')->where('user_id', $user->id)->update([
            'recovery' => json_encode(array_map(self::digest(...), $codes), JSON_THROW_ON_ERROR),
        ]);

        return $codes;
    }

    private static function digest(string $code): string
    {
        return hash_hmac('sha256', strtoupper(str_replace(['-', ' '], '', trim($code))), config('app.key'));
    }

    /** Serialize the verifier and consume each time slot or recovery code exactly once. */
    public static function confirm(User $user, mixed $input, bool $allowRecovery = false, ?string $setup = null, ?callable $complete = null): string
    {
        $key = 'principal:factor:'.$user->id;
        // The shared cache counter must survive a rolled-back verification transaction.
        $limiter = new RateLimiter(Cache::store('database'));
        if ($limiter->tooManyAttempts($key, 5) || $limiter->hit($key, 600) > 5) {
            self::fail('Trop d’essais. Attendez '.$limiter->availableIn($key).' secondes.');
        }
        $input = is_string($input) ? trim($input) : '';
        $result = DB::transaction(function () use ($user, $input, $allowRecovery, $setup, $complete) {
            $state = self::state($user, true);
            if ($complete && ! self::pending(request())) {
                self::fail('Demande expirée. Reconnectez-vous.');
            }
            $table = DB::table('principal_factors')->where('user_id', $user->id);
            if ($allowRecovery && $state->secret && ! $setup && strlen($input) >= 20) {
                $codes = json_decode($state->recovery ?? '[]', true, flags: JSON_THROW_ON_ERROR);
                foreach ($codes as $index => $digest) {
                    if (hash_equals($digest, self::digest($input))) {
                        unset($codes[$index]);
                        $table->update(['recovery' => json_encode(array_values($codes), JSON_THROW_ON_ERROR)]);
                        if ($complete) {
                            $complete('recovery', $state->generation);
                        }

                        return 'recovery';
                    }
                }
            }
            if (! ($setup ?? $state->secret) || ! preg_match('/^[0-9]{6}$/D', $input)) {
                return null;
            }
            $totp = self::authenticator($setup ?? $state->secret);
            $current = intdiv(now()->timestamp, 30);
            foreach ([$current, $current - 1, $current + 1] as $step) {
                if (($setup || $step > $state->last_step) && $totp->verify($input, $step * 30)) {
                    $update = ['last_step' => $step];
                    if ($setup) {
                        $update += ['secret' => $setup, 'enrolled_at' => now('UTC'), 'generation' => $state->generation + 1, 'recovery' => null];
                    }
                    $table->update($update);
                    if ($complete) {
                        $complete('totp', $state->generation + ($setup ? 1 : 0));
                    }

                    return 'totp';
                }
            }

            return null;
        });
        if (! $result) {
            if (! $setup) {
                PrincipalNotices::warn($user, 'attempt');
            }
            self::fail('Code incorrect, expiré ou déjà utilisé. Attendez le prochain code de l’application.');
        }
        $limiter->clear($key);

        return $result;
    }

    public static function replace(Request $request, User $user)
    {
        $next = self::begin($request, $user, 'password', true, (bool) self::state($user)->smart);
        abort_unless($request->session()->has(self::PENDING), 403);
        $request->session()->put(self::PENDING.'.setup', Crypt::encryptString(TOTP::generate(secretSize: 20)->getSecret()));

        return $next;
    }
}
