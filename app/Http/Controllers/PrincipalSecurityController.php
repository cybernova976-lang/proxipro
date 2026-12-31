<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\PrincipalDevices;
use App\Services\PrincipalFactor;
use App\Services\PrincipalNotices;
use App\Services\ProfileShareKit;
use App\Services\SecurityAlertContacts;
use App\Services\SessionInactivity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class PrincipalSecurityController extends Controller
{
    private function expired()
    {
        return redirect()->route('login')->with('error', 'La vérification a expiré. Reconnectez-vous.');
    }

    public function challenge(Request $request)
    {
        if (! ($challenge = PrincipalFactor::pending($request))) {
            return $this->expired();
        }
        [$user, $state, $pending] = $challenge;
        $mode = isset($pending['setup']) ? 'setup' : ($state->secret ? 'challenge' : 'proof');
        $data = [
            'mode' => $mode, 'mail' => SecurityAlertContacts::panel($user)['email'],
            'smart' => (bool) ($pending['smart'] ?? false),
            'reason' => $pending['reason'] ?? 'other',
            'offerKey' => $mode === 'challenge' && $state->smart && $pending['method'] !== 'passkey'
                && DB::table('principal_passkeys')->where('user_id', $user->id)->exists(),
        ];
        if ($mode === 'setup') {
            $otp = PrincipalFactor::authenticator($pending['setup']);
            $data['key'] = $otp->getSecret();
            $data['qr'] = str_replace('QR code du profil', 'QR code pour votre application d’authentification',
                app(ProfileShareKit::class)->svg($otp->getProvisioningUri()));
        }

        return view('principal.security', $data);
    }

    public function verify(Request $request)
    {
        if ($request->input('action') === 'cancel') {
            $request->session()->invalidate();

            return redirect()->route('login');
        }
        if (! ($challenge = PrincipalFactor::pending($request))) {
            return $this->expired();
        }
        [$user, $state, $pending] = $challenge;
        $setup = $pending['setup'] ?? null;
        if (! $state->secret && ! $setup) {
            if ($request->input('action') === 'send') {
                PrincipalFactor::sendProof($user, $pending);

                return redirect()->route('principal.challenge')->with('status', 'Code envoyé. Vérifiez aussi vos courriers indésirables.');
            }
            PrincipalFactor::prove($request, $user, $pending);

            return redirect()->route('principal.challenge');
        }
        $codes = null;
        PrincipalFactor::confirm($user, $request->input('factor'), true, $setup,
            function (string $factor, int $generation) use ($user, $request, $setup, $pending, &$codes) {
                if ($setup) {
                    DB::table('principal_devices')->where('user_id', $user->id)->delete();
                    DB::table('principal_passkeys')->where('user_id', $user->id)->delete();
                    DB::table('principal_factors')->where('user_id', $user->id)->update(['smart' => $pending['smart'] ?? false]);
                    $codes = PrincipalFactor::newCodes($user);
                }
                $recovery = $factor === 'recovery';
                PrincipalDevices::open($user, $request, $recovery ? 'recovery' : $pending['method'],
                    ! $recovery && $request->boolean('trust'), $generation, (bool) $setup, $pending['warning'] ?? null,
                    $pending['reason'] ?? null);
            });
        PrincipalFactor::finish($request, $user, $pending['method']);
        if ($codes) {
            return view('principal.security', ['mode' => 'codes', 'codes' => $codes]);
        }

        return PrincipalFactor::afterLogin($request, $pending['tool'] ?? null);
    }

    private function owner(Request $request): User
    {
        abort_unless(SecurityAlertContacts::eligible($request->user()), 403);

        return $request->user();
    }

    public function devices(Request $request)
    {
        $owner = $this->owner($request);
        $factor = PrincipalFactor::state($owner);
        $current = $request->session()->get(PrincipalDevices::SESSION.'.id');
        $sessions = DB::table('principal_sessions')->where('user_id', $owner->id)->whereNull('closed_at')
            ->where('last_seen_at', '>', now('UTC')->subSeconds(SessionInactivity::TIMEOUT_SECONDS))
            ->orderByDesc('last_seen_at')->get();
        $currentDevice = $sessions->firstWhere('id', $current)?->device_id;
        $devices = DB::table('principal_devices')->where('user_id', $owner->id)
            ->where(function ($query) use ($sessions) {
                $query->where('trusted_until', '>', now('UTC'))->orWhereIn('id', $sessions->pluck('device_id'));
            })->orderByDesc('updated_at')
            ->get(['id', 'label', 'browser', 'country', 'network', 'updated_at', 'trusted_until'])
            ->sortByDesc(fn ($device) => $device->id === $currentDevice)->keyBy('id');
        $recent = DB::table('principal_sessions')->where('user_id', $owner->id)
            ->where('started_at', '>=', now('UTC')->subHours(48))->whereNotNull('verification_reason')
            ->latest('started_at')->limit(12)->get(['device_id', 'browser', 'started_at', 'verification_reason']);
        $history = DB::table('principal_notices')->where('user_id', $owner->id)->latest('created_at')
            ->limit(12)->get(['created_at', 'event', 'mail_status', 'sms_status', 'push_status']);

        return view('principal.security', [
            'mode' => 'devices', 'current' => $current, 'currentDevice' => $currentDevice,
            'sessions' => $sessions, 'devices' => $devices, 'history' => $history, 'recent' => $recent,
            'enabled' => $factor->secret !== null,
            'smart' => (bool) $factor->smart,
            'keys' => DB::table('principal_passkeys')->where('user_id', $owner->id)->latest('created_at')
                ->get(['id', 'label', 'created_at', 'last_used_at']),
            'remaining' => count(json_decode($factor->recovery ?? '[]', true)),
        ]);
    }

    public function manage(Request $request)
    {
        $owner = $this->owner($request);
        $action = $request->input('action');
        $id = $request->input('id');
        $access = $request->session()->get(PrincipalDevices::SESSION);
        abort_unless(in_array($action, ['trust', 'rename', 'revoke', 'close', 'all', 'replace', 'codes', 'block', 'enable', 'disable', 'mode', 'remove_key'], true), 422);
        $enabled = PrincipalFactor::enabled($owner);
        abort_if(($enabled && $action === 'enable') || (! $enabled && in_array($action, ['disable', 'replace', 'codes', 'mode', 'remove_key'], true)), 409);
        if (in_array($action, ['trust', 'rename', 'close', 'revoke', 'remove_key'], true)) {
            abort_unless(is_string($id) && Str::isUuid($id), 422);
        }
        if ($action === 'rename') {
            $request->validate([
                'label' => ['present', 'nullable', 'string', 'max:48', 'not_regex:/[\p{C}<>]/u'],
            ], ['label.not_regex' => 'Utilisez un nom sans balises ni caractères de contrôle.'], ['label' => 'nom de l’appareil']);
        }
        if ($action === 'mode') {
            $request->validate(['protection' => 'required|in:smart,always']);
        }
        if ($action !== 'block' && (! $enabled || in_array($action, ['disable', 'mode', 'remove_key'], true))) {
            try {
                PrincipalFactor::confirmPassword($owner, $request->input('security_password'));
            } catch (ValidationException $exception) {
                if ($action === 'disable') {
                    PrincipalNotices::warn($owner, 'disable_request');
                }
                throw $exception;
            }
        }
        if ($enabled && $action !== 'block') {
            PrincipalFactor::confirm($owner, $request->input('factor'), in_array($action, ['replace', 'disable'], true));
        }
        if ($action === 'replace' || $action === 'enable') {
            return DB::transaction(function () use ($owner, $request, $access, $action) {
                PrincipalFactor::state($owner, true);
                abort_unless(PrincipalDevices::valid($request, $owner), 403);
                PrincipalDevices::close($owner, $access['id']);

                return $action === 'enable'
                    ? PrincipalFactor::begin($request, $owner, 'password', true, $request->input('protection') === 'smart')
                    : PrincipalFactor::replace($request, $owner);
            });
        }
        $codes = null;
        $logout = DB::transaction(function () use ($request, $owner, $action, $id, $access, &$codes) {
            PrincipalFactor::state($owner, true);
            abort_unless(PrincipalDevices::valid($request, $owner), 403);
            $current = DB::table('principal_sessions')->where('user_id', $owner->id)
                ->where('id', $access['id'])->sole();
            if ($action === 'mode') {
                $smart = $request->input('protection') === 'smart';
                DB::table('principal_factors')->where('user_id', $owner->id)->update(['smart' => $smart]);
                // Never promote historical alert-only devices into a second factor.
                DB::table('principal_devices')->where('user_id', $owner->id)->update(['trusted_until' => null]);
                if ($smart && $request->boolean('trust')) {
                    PrincipalDevices::trustCurrent($owner, $request, $current->device_id);
                }
                PrincipalNotices::record($owner, $smart ? 'smart_on' : 'smart_off');
            } elseif ($action === 'remove_key') {
                abort_unless(DB::table('principal_passkeys')->where('user_id', $owner->id)->where('id', $id)->delete(), 404);
                PrincipalDevices::revokeAll($owner);
                PrincipalNotices::record($owner, 'key_removed');

                return true;
            } elseif ($action === 'disable') {
                PrincipalDevices::revokeAll($owner);
                DB::table('principal_passkeys')->where('user_id', $owner->id)->delete();
                DB::table('principal_factors')->where('user_id', $owner->id)->update([
                    'secret' => null, 'enrolled_at' => null, 'recovery' => null, 'last_step' => 0, 'smart' => false,
                ]);
                PrincipalNotices::record($owner, 'disabled');

                return true;
            } elseif ($action === 'codes') {
                $codes = PrincipalFactor::newCodes($owner);
                PrincipalNotices::record($owner, 'recovery');
            } elseif ($action === 'close') {
                PrincipalDevices::close($owner, $id);

                return $access['id'] === $id;
            } elseif (in_array($action, ['trust', 'rename', 'revoke'], true)) {
                $device = DB::table('principal_devices')->where('user_id', $owner->id)->where('id', $id);
                if ($action === 'trust') {
                    abort_unless($current->device_id === $id, 403);
                    PrincipalDevices::trustCurrent($owner, $request, $id);
                } elseif ($action === 'rename') {
                    abort_unless($device->exists(), 404);
                    $device->update(['label' => $request->input('label')]);
                } else {
                    abort_unless($device->delete(), 404);

                    return $current->device_id === $id;
                }
            } else {
                PrincipalDevices::revokeAll($owner, $action === 'block');
                if ($action === 'block') {
                    PrincipalNotices::record($owner, 'blocked');
                }

                return true;
            }

            return false;
        });
        if ($logout) {
            $response = $this->exit($request, $action === 'block');
            if ($action === 'remove_key') {
                return $response->with('success', 'Clé retirée. Reconnectez-vous pour continuer.');
            }

            return $action === 'disable' ? $response->with('success', 'Double authentification désactivée. Toutes les sessions ont été fermées.') : $response;
        }
        if ($codes) {
            return view('principal.security', ['mode' => 'codes', 'codes' => $codes]);
        }

        $status = match ($action) {
            'rename' => 'Nom de l’appareil mis à jour.',
            'revoke' => 'Appareil retiré et sessions associées fermées.',
            'trust' => 'Ce navigateur est reconnu pendant 30 jours.',
            default => 'Modification enregistrée.',
        };

        return redirect()->route('principal.devices')->with('status', $status);
    }

    private function incident(string $id, bool $lock = false): User
    {
        $row = DB::table('principal_notices')->where('id', $id)->whereNull('handled_at')
            ->whereNotIn('event', ['blocked', 'attack'])->where('created_at', '>', now('UTC')->subDay())
            ->when($lock, fn ($query) => $query->lockForUpdate())->first();
        abort_unless($row, 410);
        $user = User::find($row->user_id);
        abort_unless(SecurityAlertContacts::eligible($user), 403);

        return $user;
    }

    public function report(string $notice)
    {
        $this->incident($notice);

        return view('principal.security', ['mode' => 'report']);
    }

    public function block(Request $request, string $notice)
    {
        $user = DB::transaction(function () use ($notice) {
            $owner = $this->incident($notice, true);
            PrincipalFactor::state($owner, true);
            PrincipalDevices::revokeAll($owner, true);
            DB::table('principal_notices')->where('user_id', $owner->id)->whereNull('handled_at')
                ->update(['handled_at' => now('UTC')]);
            PrincipalNotices::record($owner, 'blocked');

            return $owner;
        });
        if ($request->user()?->is($user)) {
            return $this->exit($request, true);
        }

        return view('principal.security', ['mode' => 'blocked']);
    }

    private function exit(Request $request, bool $blocked)
    {
        Auth::logoutCurrentDevice();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return $blocked ? view('principal.security', ['mode' => 'blocked']) : redirect()->route('login');
    }
}
