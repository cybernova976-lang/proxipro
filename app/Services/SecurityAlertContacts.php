<?php

namespace App\Services;

use App\Mail\SecurityAlertMail;
use App\Models\User;
use App\Support\PhoneNumber;
use DomainException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Security alerts have their own opt-in, independent of invoicing and marketing. */
final class SecurityAlertContacts
{
    public const MODES = [
        'mail' => 'E-mail uniquement',
        'both' => 'E-mail et SMS',
        'sms' => 'SMS avec e-mail de secours',
    ];

    public static function eligible(?User $actor): bool
    {
        return $actor?->is_active && $actor->isPrincipalAdmin() && $actor->email_verified_at
            && filter_var($actor->email, FILTER_VALIDATE_EMAIL);
    }

    public static function phone(User $actor): ?string
    {
        return PhoneNumber::international($actor->phone, $actor->country);
    }

    private static function reference(User $actor): string
    {
        return hash_hmac('sha256', 'security|'.$actor->id.'|'.self::phone($actor), config('app.key'));
    }

    private static function key(User $actor): string
    {
        return 'security-alerts:verify:'.$actor->id;
    }

    public static function verified(User $actor, ?object $row): bool
    {
        return $row?->phone_ref && self::phone($actor) && hash_equals($row->phone_ref, self::reference($actor));
    }

    public static function panel(User $actor): array
    {
        $row = DB::table('security_alert_preferences')->where('user_id', $actor->id)->first();
        $verified = self::verified($actor, $row);
        $phone = self::phone($actor);
        $challenge = Cache::store('database')->get(self::key($actor));
        [$name, $domain] = array_pad(explode('@', $actor->email, 2), 2, '');

        return [
            'ready' => self::eligible($actor),
            'email' => mb_substr($name, 0, 2).'•••@'.$domain,
            'phone' => $phone ? substr($phone, -4) : null,
            'sms' => SmsSender::enabled(),
            'verified' => $verified,
            'challenge' => $challenge && hash_equals($challenge['ref'], self::reference($actor)),
            'mode' => $verified ? $row->mode : 'mail',
            'checked' => $row?->checked_at,
            'used' => SecurityAlertDelivery::smsUsed($actor->id),
            'last' => DB::table('security_alert_deliveries')->where('user_id', $actor->id)->latest('id')->first(),
        ];
    }

    public static function update(User $actor, string $action, ?string $mode, ?string $code): string
    {
        $key = self::key($actor);
        $cache = Cache::store('database');
        $lock = $cache->lock($key.':lock', 45);
        if (! $lock->get()) {
            throw new DomainException('Une opération est déjà en cours. Patientez quelques instants.');
        }

        try {
            $actor->refresh();
            abort_unless(self::eligible($actor), 403);
            if ($action === 'test') {
                self::reserve($key.':test');
                try {
                    self::sendMail($actor, [], now('UTC')->toDateTimeString());
                } catch (Throwable) {
                    throw new DomainException('Le service e-mail n’a pas confirmé l’envoi du test. Réessayez plus tard.');
                }

                return 'E-mail de test transmis au service d’envoi. Vérifiez aussi vos courriers indésirables.';
            }
            if ($action === 'cancel') {
                $cache->forget($key);
                return 'Vérification annulée. Vos préférences sont conservées.';
            }

            DB::table('security_alert_preferences')->insertOrIgnore(['user_id' => $actor->id]);
            $settings = DB::table('security_alert_preferences')->where('user_id', $actor->id);
            if ($action === 'request') {
                if (! ($phone = self::phone($actor)) || ! SmsSender::enabled()) {
                    throw new DomainException('Vérifiez votre numéro de téléphone et la disponibilité du service SMS.');
                }
                self::reserve($key.':otp');
                $otp = (string) random_int(100000, 999999);
                $cache->put($key, [
                    'hash' => Hash::make($otp), 'ref' => self::reference($actor),
                    'attempts' => 0, 'until' => now()->addMinutes(10)->timestamp,
                ], 600);
                try {
                    app(SmsSender::class)->send($phone, "Prokejem - Code pour activer vos alertes de securite : $otp. Valable 10 min. Ne le partagez pas.");
                } catch (Throwable) {
                    $cache->forget($key);
                    throw new DomainException('Envoi du code non confirmé. Vos préférences restent inchangées.');
                }

                return 'Code transmis par SMS. Saisissez-le dans les 10 minutes pour activer les alertes.';
            }
            if ($action === 'verify') {
                $challenge = $cache->get($key);
                if (! $challenge || $challenge['until'] <= now()->timestamp || ! self::phone($actor)
                    || ! hash_equals($challenge['ref'], self::reference($actor))) {
                    $cache->forget($key);
                    throw new DomainException('Code expiré ou numéro modifié. Demandez un nouveau code.');
                }
                if (! Hash::check((string) $code, $challenge['hash'])) {
                    if (++$challenge['attempts'] >= 5) {
                        $cache->forget($key);
                        throw new DomainException('Cinq essais incorrects. Demandez un nouveau code.');
                    }
                    $cache->put($key, $challenge, max(1, $challenge['until'] - now()->timestamp));
                    throw new DomainException('Code incorrect. Vérifiez les six chiffres reçus.');
                }
                $settings->update(['phone_ref' => self::reference($actor), 'mode' => $mode]);
            } elseif ($action === 'save') {
                if ($mode !== 'mail' && ! self::verified($actor, $settings->first())) {
                    throw new DomainException('Confirmez votre numéro avant de choisir les SMS.');
                }
                $settings->update(['mode' => $mode] + ($mode === 'mail' ? ['phone_ref' => null] : []));
            }
            $cache->forget($key);

            return 'Préférences enregistrées. '.self::MODES[$mode].'.';
        } finally {
            $lock->release();
        }
    }

    private static function reserve(string $key): void
    {
        $cache = Cache::store('database');
        if (! $cache->add($key.':wait', true, 90)) {
            throw new DomainException('Patientez 90 secondes entre deux demandes.');
        }
        $cache->add($key.':count', 0, 86400);
        if ($cache->increment($key.':count') > 3) {
            throw new DomainException('La limite de trois demandes par 24 h est atteinte. Réessayez plus tard.');
        }
    }

    public static function sendMail(User $actor, array $kinds, string $occurredAt): void
    {
        if (! self::eligible($actor) || (app()->isProduction() && in_array(config('mail.default'), ['log', 'array'], true))) {
            throw new DomainException('Envoi indisponible.');
        }
        $sent = Mail::to($actor->email)->send(new SecurityAlertMail($kinds, $occurredAt));
        if (! $sent && app()->isProduction()) {
            throw new DomainException('Envoi non confirmé.');
        }
    }
}
