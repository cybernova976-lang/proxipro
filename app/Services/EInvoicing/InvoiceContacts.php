<?php

namespace App\Services\EInvoicing;

use App\Models\User;
use App\Services\SmsSender;
use App\Support\PhoneNumber;
use DomainException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/** An opt-in is tied to the verified profile number. Never send a decision to a newly edited number. */
final class InvoiceContacts
{
    public static function settings(): object
    {
        $row = DB::table('einvoice_alert_settings')->find(1);
        $row->channels = $row->channels === null ? InvoiceAlerts::defaults() : json_decode($row->channels, true, flags: JSON_THROW_ON_ERROR);
        if ($row->sms_month !== now('Europe/Paris')->format('Y-m')) {
            $row->sms_used = 0;
        }

        return $row;
    }

    public static function phone(User $user): ?string
    {
        return PhoneNumber::international($user->phone, $user->country);
    }

    private static function fingerprint(User $user): string
    {
        return hash_hmac('sha256', $user->id.'|'.self::phone($user), config('app.key'));
    }

    public static function preferences(User $user): array
    {
        $contact = DB::table('einvoice_contacts')->where('user_id', $user->id)->first();
        $phone = self::phone($user);

        return ['push' => (bool) ($contact->push ?? true),
            'sms' => $phone && $contact?->phone_ref && hash_equals($contact->phone_ref, self::fingerprint($user)),
            'last' => $phone ? substr($phone, -4) : null,
            'enabled' => self::settings()->sms_limit > 0 && SmsSender::enabled(),
            'challenge' => Cache::store('database')->has('fx:phone:'.$user->id)];
    }

    /** Count verification codes as well as messages. A network timeout never releases an uncertain charge. */
    public static function reserveSms(): bool
    {
        if (! SmsSender::enabled()) {
            return false;
        }

        return DB::transaction(function () {
            $record = DB::table('einvoice_alert_settings')->lockForUpdate()->find(1);
            $month = now('Europe/Paris')->format('Y-m');
            $used = $record->sms_month === $month ? $record->sms_used : 0;
            if ($record->sms_limit <= $used) {
                return false;
            }
            DB::table('einvoice_alert_settings')->where('id', 1)->update(['sms_used' => $used + 1, 'sms_month' => $month]);

            return true;
        });
    }

    public static function update(User $user, array $data): string
    {
        $key = 'fx:phone:'.$user->id;
        $cache = Cache::store('database');
        $lock = $cache->lock($key.':lock', 30);
        if (! $lock->get()) {
            throw new DomainException('Une vérification est déjà en cours.');
        }
        try {
            $changes = ['updated_at' => now()];
            if ($data['action'] === 'request') {
                $phone = self::phone($user);
                if (! $phone || ! PartnerAccess::enabled($user) || ! $user->email_verified_at
                    || RateLimiter::tooManyAttempts($key.':rate', 3) || $cache->has($key.':wait')) {
                    throw new DomainException('Vérifiez votre profil et votre téléphone ou patientez avant de redemander un code.');
                }
                if (! self::reserveSms()) {
                    throw new DomainException('Le service SMS est indisponible ou son plafond est atteint. Les décisions restent envoyées par e-mail.');
                }
                $code = (string) random_int(100000, 999999);
                RateLimiter::hit($key.':rate', 86400);
                $cache->put($key.':wait', true, 90);
                $cache->put($key, ['code' => Hash::make($code), 'phone' => self::fingerprint($user),
                    'expires' => now()->addMinutes(10)->timestamp, 'attempts' => 0], 600);
                try {
                    app(SmsSender::class)->send($phone, "Prokejem - Confirmation des alertes de facturation. Code $code valable 10 min. Ne le partagez pas.");
                } catch (Throwable) {
                    $cache->forget($key);
                    throw new DomainException('Le code n’a pas pu être envoyé. L’e-mail reste actif.');
                }

                return 'Saisissez le code reçu par SMS dans les dix minutes.';
            }
            if ($data['action'] === 'verify') {
                $challenge = $cache->get($key);
                if (! $challenge || $challenge['expires'] <= now()->timestamp || $challenge['phone'] !== self::fingerprint($user)
                    || ! self::settings()->sms_limit || ! PartnerAccess::enabled($user)) {
                    $cache->forget($key);
                    throw new DomainException('Code expiré ou numéro modifié.');
                }
                if (! Hash::check((string) $data['code'], $challenge['code'])) {
                    if (++$challenge['attempts'] >= 5) {
                        $cache->forget($key);
                    } else {
                        $cache->put($key, $challenge, max(1, $challenge['expires'] - now()->timestamp));
                    }
                    throw new DomainException('Code incorrect. Après cinq essais, demandez un nouveau code.');
                }
                $cache->forget($key);
                $changes['phone_ref'] = self::fingerprint($user);
            } elseif ($data['action'] === 'email') {
                $cache->forget($key);
                $changes['phone_ref'] = null;
            } else {
                $changes['push'] = (bool) ($data['push'] ?? false);
            }
            DB::table('einvoice_contacts')->updateOrInsert(['user_id' => $user->id], $changes);

            return 'Préférences de facturation enregistrées.';
        } finally {
            $lock->release();
        }
    }
}
