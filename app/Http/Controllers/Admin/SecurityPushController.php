<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\PrincipalDevices;
use App\Services\PrincipalFactor;
use App\Services\PrincipalNotices;
use App\Services\SecurityAlertContacts;
use App\Services\SecurityPush;
use App\Services\SecurityPushSender;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SecurityPushController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $owner = $request->user();
        abort_unless(SecurityAlertContacts::eligible($owner) && PrincipalFactor::enabled($owner)
            && PrincipalDevices::valid($request, $owner) && $request->isJson() && $request->expectsJson(), 403);
        $data = $request->validate([
            'action' => 'required|string|in:enable,disable,test',
            'device' => 'required_if:action,disable|prohibited_unless:action,disable|uuid',
            'subscription' => 'required_if:action,enable|prohibited_unless:action,enable|array:endpoint,keys',
            'subscription.endpoint' => 'required_if:action,enable|string|max:2048',
            'subscription.keys' => 'required_if:action,enable|array:p256dh,auth',
            'subscription.keys.p256dh' => ['required_if:action,enable', 'string', 'regex:/^[A-Za-z0-9_-]{87}$/D'],
            'subscription.keys.auth' => ['required_if:action,enable', 'string', 'regex:/^[A-Za-z0-9_-]{22}$/D'],
        ]);
        $current = SecurityPush::currentDevice($request);
        abort_unless($current, 403);
        $action = $data['action'];
        if ($action === 'test') {
            $target = SecurityPush::devices($owner->id)->where('p.device_id', $current)
                ->first(['p.device_id', 'p.endpoint_hash', 'p.subscription']);
            abort_unless($target, 404);
            $result = SecurityPush::notify($target, 'test', 'test');

            return response()->json(['status' => $result], $result === 'sent' ? 200 : 422);
        }

        if ($action === 'enable') {
            abort_unless(SecurityPushSender::configured(), 503);
            $subscription = $data['subscription'];
            if (! SecurityPushSender::accepts($subscription['endpoint'])
                || ! str_starts_with((string) base64_decode(strtr($subscription['keys']['p256dh'], '-_', '+/'), true), "\x04")) {
                throw ValidationException::withMessages(['subscription' => 'Service de notifications incompatible avec ce navigateur.']);
            }
        }

        PrincipalFactor::confirm($owner, $request->input('factor'));
        DB::transaction(function () use ($request, $owner, $data, $current, $action) {
            $state = PrincipalFactor::state($owner, true);
            abort_unless($state->secret && PrincipalDevices::valid($request, $owner), 403);
            $devices = SecurityPush::devices($owner->id);
            if ($action === 'disable') {
                abort_unless($devices->where('p.device_id', $data['device'])->exists(), 404);
                DB::table('principal_push_devices')->where('device_id', $data['device'])->delete();
                PrincipalNotices::record($owner, 'push_removed');

                return;
            }

            $subscription = $data['subscription'] + ['contentEncoding' => 'aes128gcm'];
            $hash = hash('sha256', $subscription['endpoint']);
            $same = (clone $devices)->where('p.endpoint_hash', $hash)->value('p.device_id');
            if ($same && $same !== $current) {
                // A browser may renew its device cookie after clearing site data.
                DB::table('principal_push_devices')->where('device_id', $same)->delete();
            }
            if ($devices->where('p.device_id', '!=', $current)->count() >= SecurityPush::MAX_DEVICES) {
                throw ValidationException::withMessages(['device' => 'Retirez un appareil avant d’en ajouter un autre.']);
            }
            $now = now('UTC');
            DB::table('principal_push_devices')->updateOrInsert(['device_id' => $current], [
                'endpoint_hash' => $hash,
                'subscription' => Crypt::encryptString(json_encode($subscription, JSON_THROW_ON_ERROR)),
                'created_at' => $now, 'updated_at' => $now,
            ]);
            PrincipalNotices::record($owner, 'push_added');
        });

        return response()->json(['status' => $action === 'enable' ? 'enabled' : 'disabled']);
    }
}
