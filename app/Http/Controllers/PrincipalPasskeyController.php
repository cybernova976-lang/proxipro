<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\PrincipalDevices;
use App\Services\PrincipalFactor;
use App\Services\PrincipalNotices;
use App\Services\PrincipalPasskeys;
use App\Services\SecurityAlertContacts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class PrincipalPasskeyController extends Controller
{
    private const SLOT = 'principal_key_request';

    private function service(Request $request): PrincipalPasskeys
    {
        $origin = rtrim((string) config('app.url'), '/');
        $local = ! app()->isProduction() && parse_url($origin, PHP_URL_HOST) === 'localhost';
        abort_unless(($local || str_starts_with($origin, 'https://')) && $request->isJson()
            && $request->header('Origin') === $origin && $request->getSchemeAndHttpHost() === $origin, 403);

        return new PrincipalPasskeys($origin);
    }

    private function candidate(Request $request, string $purpose): ?User
    {
        if ($purpose === 'register') {
            $user = $request->user();
            abort_unless(SecurityAlertContacts::eligible($user) && PrincipalFactor::enabled($user), 403);

            return $user;
        }
        abort_if($request->user(), 403);
        if ($purpose === 'second') {
            $pending = PrincipalFactor::pending($request);
            abort_unless($pending && $pending[1]->secret && $pending[1]->smart
                && in_array($pending[2]['method'], ['password', 'google'], true) && ! isset($pending[2]['setup']), 403);

            return $pending[0];
        }
        abort_unless($purpose === 'login', 422);

        return null;
    }

    public function options(Request $request)
    {
        $service = $this->service($request);
        $purpose = $request->validate(['purpose' => 'required|string|in:login,register,second'])['purpose'];
        $owner = $this->candidate($request, $purpose);
        $register = $purpose === 'register';
        if ($register) {
            $request->validate(['label' => 'required|string|max:60']);
            if (DB::table('principal_passkeys')->where('user_id', $owner->id)->count() >= 8) {
                throw ValidationException::withMessages(['label' => 'Retirez une ancienne clé avant d’en ajouter une autre.']);
            }
            PrincipalFactor::confirmPassword($owner, $request->input('security_password'));
            PrincipalFactor::confirm($owner, $request->input('factor'));
        }
        $challenge = Str::random(48);
        $request->session()->put(self::SLOT, [
            'challenge' => $challenge, 'purpose' => $purpose, 'id' => $owner?->id,
            'label' => $register ? $request->input('label') : null, 'until' => now()->timestamp + 120,
            'session' => $request->session()->getId(),
        ]);

        return response($service->options($challenge, $register ? $owner : null), 200, ['Content-Type' => 'application/json']);
    }

    public function verify(Request $request): JsonResponse
    {
        $service = $this->service($request);
        $slot = $request->session()->pull(self::SLOT);
        if (! $slot || $slot['until'] <= now()->timestamp || $slot['purpose'] !== $request->input('purpose')
            || $slot['session'] !== $request->session()->getId()) {
            PrincipalPasskeys::invalid();
        }
        $purpose = $slot['purpose'];
        $candidate = $this->candidate($request, $purpose);
        if ($candidate?->id !== $slot['id'] || strlen($request->getContent()) > 32768) {
            PrincipalPasskeys::invalid();
        }
        $request->validate(['credential' => 'required|array', 'credential.id' => ['required', 'string', 'max:1400', 'regex:/^[A-Za-z0-9_-]+$/D']]);
        $hash = hash('sha256', $request->input('credential.id'));
        // Unknown keys must never lock the principal's row or write shared cache entries.
        $owner = $candidate;
        if ($purpose === 'login') {
            $id = DB::table('principal_passkeys')->where('credential_hash', $hash)->value('user_id');
            $owner = $id ? User::find($id) : null;
        }
        // Atomically consume the challenge even with simultaneous responses.
        if (! SecurityAlertContacts::eligible($owner)
            || ! Cache::store('database')->add('principal:used:'.$slot['challenge'], 1, 150)) {
            PrincipalPasskeys::invalid();
        }

        return DB::transaction(function () use ($request, $service, $purpose, $slot, $owner, $hash) {
            $state = PrincipalFactor::state($owner, true);
            $owner = $owner->fresh();
            if (! SecurityAlertContacts::eligible($owner) || ! $state->secret || $state->reset_required) {
                PrincipalPasskeys::invalid();
            }
            $keys = DB::table('principal_passkeys')->where('user_id', $owner->id);
            $key = (clone $keys)->where('credential_hash', $hash)->lockForUpdate()->first();
            $now = now('UTC');
            if ($purpose === 'register') {
                if ($key || $keys->count() >= 8 || ! PrincipalDevices::valid($request, $owner)) {
                    PrincipalPasskeys::invalid();
                }
                $encrypted = $service->check($owner, $slot['challenge'], $request->input('credential'), null);
                DB::table('principal_passkeys')->insert([
                    'user_id' => $owner->id, 'id' => (string) Str::uuid(), 'label' => $slot['label'],
                    'credential_hash' => $hash, 'credential' => $encrypted, 'created_at' => $now, 'updated_at' => $now,
                ]);
                PrincipalNotices::record($owner, 'key_added');
                $request->session()->flash('status', 'Clé enregistrée. Elle est disponible à votre prochaine connexion.');

                return response()->json(['next' => route('principal.devices').'#cles']);
            }
            if (! $key) {
                PrincipalPasskeys::invalid();
            }
            $encrypted = $service->check($owner, $slot['challenge'], $request->input('credential'), $key->credential);
            $keys->where('id', $key->id)->update(['credential' => $encrypted, 'last_used_at' => $now, 'updated_at' => $now]);
            if ($purpose === 'second') {
                $this->candidate($request, 'second');
                $pending = PrincipalFactor::pending($request);
                PrincipalDevices::open($owner, $request, 'passkey', $request->boolean('trust'), $state->generation,
                    warning: $pending[2]['warning'] ?? null, reason: $pending[2]['reason'] ?? null);
                PrincipalFactor::finish($request, $owner, 'passkey');

                return response()->json(['next' => PrincipalFactor::afterLogin($request, $pending[2]['tool'] ?? null)->getTargetUrl()]);
            }
            $redirect = PrincipalFactor::begin($request, $owner, 'passkey');

            return response()->json(['next' => $redirect->getTargetUrl()]);
        });
    }
}
