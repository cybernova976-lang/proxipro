<?php

namespace App\Services;

use App\Http\Middleware\TrafficGuard;
use App\Models\User;
use App\Support\AutomatedTraffic;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\RateLimiter;

final class SignupGuard
{
    private const FORM_LIFETIME = 7200;

    /** No JavaScript, delay or new field to fill in. Distinct opaque token per tab. */
    public static function formToken(): string
    {
        return Crypt::encryptString(csrf_token().'|'.now()->timestamp);
    }

    /** Called only after validation, including a verified Google callback for a NEW member. */
    public static function admit(Request $request, bool $google = false): ?string
    {
        $network = TrafficGuard::networkKey($request);
        $session = hash('sha256', $request->session()->getId());
        $at = null;
        $token = $request->input('_form_token');
        $bound = false;
        if (! $google && is_string($token) && strlen($token) <= 1024) {
            try {
                [$csrf, $stamp] = array_pad(explode('|', Crypt::decryptString($token), 2), 2, null);
                $bound = hash_equals((string) $request->session()->token(), $csrf) && ctype_digit((string) $stamp);
                $at = $bound ? (int) $stamp : null;
            } catch (DecryptException) {
                // Give an invalid or expired form the same recovery path.
            }
        }

        if (! $google && $token !== null && (! $bound || now()->timestamp - $at >= self::FORM_LIFETIME)) {
            MemberSignals::record(null, 'signup_invalid');

            return 'Ce formulaire a expiré. Vérifiez vos informations et renvoyez le formulaire actualisé.';
        }

        $attempt = RateLimiter::hit('signup:session:'.$session, 600);
        if ($attempt > 3 || RateLimiter::hit('signup:network:'.$network, 600) > 20
            || (! $google && ! $bound && RateLimiter::hit('signup:legacy:'.$network, 600) > 3)) {
            MemberSignals::record(null, 'signup_block');

            return 'Plusieurs inscriptions se sont suivies. Réessayez dans quelques minutes.';
        }

        if ($bound && ! Cache::add('signup:used:'.hash('sha256', $token), 1, self::FORM_LIFETIME)) {
            MemberSignals::record(null, 'signup_repeat');

            return 'Ce formulaire a déjà servi. Vérifiez votre boîte e-mail ou utilisez le nouveau formulaire.';
        }

        // Fast autofill alone is normal. Correlate with repeated validated signups.
        if ($attempt > 1 && ! $google && (! $bound || now()->timestamp - $at < 3)) {
            $request->attributes->set('pk.signup_pattern', true);
        }

        return null;
    }

    public static function registered(Request $request, User $user): void
    {
        if ($request->attributes->get('pk.signup_pattern')) {
            MemberSignals::record($user->id, 'signup_pattern');
        }
        if (AutomatedTraffic::forRequest($request)) {
            MemberSignals::record($user->id, 'agent');
        }
    }
}
