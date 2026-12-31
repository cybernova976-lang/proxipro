<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Security subscriptions are distinct from messages, ads and other accounts on the browser. */
final class SecurityPush
{
    public const MAX_DEVICES = 4;
    private const TABLES = ['principal_notices', 'security_alert_deliveries'];

    public static function devices(int $userId): Builder
    {
        return DB::table('principal_push_devices as p')->join('principal_devices as d', 'd.id', '=', 'p.device_id')
            ->where('d.user_id', $userId);
    }

    public static function currentDevice(Request $request): ?string
    {
        return DB::table('principal_sessions')->where('user_id', $request->user()->id)
            ->where('id', $request->session()->get(PrincipalDevices::SESSION.'.id'))
            ->whereNull('closed_at')->value('device_id');
    }

    public static function initialStatus(int $userId): string
    {
        return self::devices($userId)->exists() ? 'pending' : 'off';
    }

    public static function afterResponse(int $userId, string $id): void
    {
        if (app()->runningInConsole()) {
            return;
        }
        // A scheduled sweep also handles an interrupted HTTP process or an uncommitted transaction.
        app()->terminating(static function () use ($userId, $id) {
            try {
                if (SecurityAlertContacts::eligible(User::find($userId))) {
                    self::deliver($userId, 'principal_notices', $id);
                }
            } catch (Throwable) {
                // A failed push must not affect login or disclose the subscription in logs.
            }
        });
    }

    public static function drain(User $owner): void
    {
        foreach (self::TABLES as $table) {
            $query = DB::table($table)->where('user_id', $owner->id);
            (clone $query)->where('push_status', 'sending')->where('created_at', '<', now('UTC')->subMinutes(5))
                ->update(['push_status' => 'uncertain']);
            foreach ($query->where('push_status', 'pending')->orderBy('created_at')->limit(4)->pluck('id') as $id) {
                self::deliver($owner->id, $table, $id);
            }
        }
    }

    private static function deliver(int $userId, string $table, int|string $id): void
    {
        $query = DB::table($table)->where('user_id', $userId)->where('id', $id);
        if (! (clone $query)->where('push_status', 'pending')->update(['push_status' => 'sending'])) {
            return;
        }
        $status = 'failed';
        try {
            $principal = $table === 'principal_notices';
            $row = $query->first(['created_at', $principal ? 'event' : 'kinds']);
            $event = $principal ? $row->event : 'incident';
            $targets = self::devices($userId)->where('p.created_at', '<=', $row->created_at)
                ->get(['p.device_id', 'p.endpoint_hash', 'p.subscription']);
            $sent = 0;
            foreach ($targets as $target) {
                if (self::notify($target, $event, $table.'-'.$id) === 'sent') {
                    $sent++;
                }
            }
            $status = match (true) {
                $targets->isEmpty() => 'off',
                $sent === $targets->count() => 'sent',
                $sent > 0 => 'partial',
                default => 'failed',
            };
        } catch (Throwable) {
            // No retries when the provider may already have accepted the notification.
        }
        $query->update(['push_status' => $status]);
    }

    public static function notify(object $target, string $event, string $tag): string
    {
        // Only generic information is shown on a locked screen. No signed links or personal data.
        $message = match ($event) {
            'test' => 'Test réussi sur cet appareil. Vos alertes de sécurité sont activées.',
            'password_seen' => 'Mot de passe accepté. Une vérification supplémentaire a été demandée.',
            'login' => 'Nouvelle connexion à vérifier. Consultez vos appareils.',
            'recognized_ip' => 'Nouvelle adresse IP sur un appareil reconnu. Consultez vos appareils.',
            'attempt' => 'Code de sécurité refusé. Vérifiez cette tentative.',
            'incident', 'attack' => 'Activité inhabituelle détectée. Consultez le journal de sécurité.',
            default => 'Une opération de sécurité est à vérifier dans votre espace.',
        };
        try {
            $subscription = json_decode(Crypt::decryptString($target->subscription), true, flags: JSON_THROW_ON_ERROR);
            $payload = json_encode(['body' => $message, 'tag' => 'security-'.$tag, 'activity' => $event === 'incident'],
                JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            $status = app(SecurityPushSender::class)->send($subscription, $payload);
            if ($status === 'expired') {
                DB::table('principal_push_devices')->where('device_id', $target->device_id)
                    ->where('endpoint_hash', $target->endpoint_hash)->delete();
            }

            return $status;
        } catch (Throwable) {
            return 'failed';
        }
    }
}
