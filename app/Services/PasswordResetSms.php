<?php

namespace App\Services;

use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Code à six chiffres envoyé par SMS pour choisir un nouveau mot de passe.
 * Un seul code valable à la fois par compte, gardé chiffré : il expire après
 * dix minutes ou cinq essais. Un nouveau code ne part qu'une minute après le
 * précédent, et au plus cinq fois par jour et par compte (chaque SMS est payé).
 */
class PasswordResetSms
{
    public const RESEND_SECONDS = 60;

    public const CODE_MINUTES = 10;

    public const MAX_ATTEMPTS = 5;

    public const DAILY_LIMIT = 5;

    public function __construct(private SmsSender $sender) {}

    public static function enabled(): bool
    {
        return SmsSender::enabled();
    }

    public function recipientFor(User $user): ?string
    {
        return PhoneNumber::international($user->phone, $user->country);
    }

    public function secondsBeforeResend(User $user): int
    {
        $sentAt = (int) ($this->state($user)['sent_at'] ?? 0);

        return $sentAt > 0 ? max(0, self::RESEND_SECONDS - (now()->getTimestamp() - $sentAt)) : 0;
    }

    /** @return 'sent'|'wait'|'limit'|'no_phone'|'failed' */
    public function send(User $user): string
    {
        $recipient = $this->recipientFor($user);
        if ($recipient === null) {
            return 'no_phone';
        }
        if ($this->secondsBeforeResend($user) > 0) {
            return 'wait';
        }
        $dailyKey = 'password-sms-day:'.$user->id;
        if (RateLimiter::tooManyAttempts($dailyKey, self::DAILY_LIMIT)) {
            return 'limit';
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        try {
            $this->sender->send($recipient, 'Prokejem : votre code pour choisir un nouveau mot de passe est '.$code.'. Il expire dans '.self::CODE_MINUTES.' minutes. Ne le communiquez à personne.');
        } catch (\Throwable $error) {
            report($error);

            return 'failed';
        }

        RateLimiter::hit($dailyKey, 86400);
        Cache::put($this->key($user), [
            'hash' => $this->hash($code),
            'sent_at' => now()->getTimestamp(),
            'expires_at' => now()->addMinutes(self::CODE_MINUTES)->getTimestamp(),
            'attempts' => 0,
        ], now()->addMinutes(self::CODE_MINUTES));

        return 'sent';
    }

    /** @return 'ok'|'invalid'|'expired'|'blocked' */
    public function verify(User $user, string $code): string
    {
        $state = $this->state($user);
        if ($state === null || (int) $state['expires_at'] < now()->getTimestamp()) {
            return 'expired';
        }
        if ((int) $state['attempts'] >= self::MAX_ATTEMPTS) {
            return 'blocked';
        }

        if (! hash_equals((string) $state['hash'], $this->hash($code))) {
            $state['attempts'] = (int) $state['attempts'] + 1;
            Cache::put($this->key($user), $state, now()->setTimestamp((int) $state['expires_at']));

            return $state['attempts'] >= self::MAX_ATTEMPTS ? 'blocked' : 'invalid';
        }

        Cache::forget($this->key($user));

        return 'ok';
    }

    public function attemptsLeft(User $user): int
    {
        return max(0, self::MAX_ATTEMPTS - (int) ($this->state($user)['attempts'] ?? 0));
    }

    private function state(User $user): ?array
    {
        $state = Cache::get($this->key($user));

        return is_array($state) ? $state : null;
    }

    private function key(User $user): string
    {
        return 'password-sms-code:'.$user->id;
    }

    private function hash(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }
}
