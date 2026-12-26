<?php

namespace App\Services;

use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

/** No redirects or user-selected destinations. Only browser push services. */
class SecurityPushSender
{
    public static function configured(): bool
    {
        return filled(config('webpush.vapid.public_key')) && filled(config('webpush.vapid.private_key'));
    }

    public static function accepts(string $endpoint): bool
    {
        return strlen($endpoint) <= 2048 && filter_var($endpoint, FILTER_VALIDATE_URL)
            && preg_match('~\Ahttps://(?:fcm\.googleapis\.com|updates\.push\.services\.mozilla\.com|(?:[a-z0-9-]+\.)*push\.apple\.com|(?:[a-z0-9-]+\.)*notify\.windows\.com)/[^\s#\\\\]+\z~iD', $endpoint) === 1;
    }

    public function send(array $subscription, string $payload): string
    {
        if (! self::configured() || ! self::accepts($subscription['endpoint'])) {
            return 'failed';
        }
        $webpush = new WebPush(['VAPID' => [
            'subject' => config('webpush.vapid.subject') ?: config('app.url'),
            'publicKey' => config('webpush.vapid.public_key'),
            'privateKey' => config('webpush.vapid.private_key'),
        ]], [], 4, ['allow_redirects' => false, 'connect_timeout' => 2] + config('webpush.client_options', []));
        $report = $webpush->sendOneNotification(Subscription::create($subscription), $payload, [
            'TTL' => 3600, 'urgency' => 'high',
        ]);

        $status = $report->getResponse()?->getStatusCode();

        return $report->isSuccess() && $status >= 200 && $status < 300
            ? 'sent' : ($report->isSubscriptionExpired() ? 'expired' : 'failed');
    }
}
