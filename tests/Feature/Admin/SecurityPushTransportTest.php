<?php

namespace Tests\Feature\Admin;

use App\Services\SecurityPushSender;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Minishlink\WebPush\VAPID;
use Tests\TestCase;

final class SecurityPushTransportTest extends TestCase
{
    public function test_push_uses_the_configured_library_and_respects_browser_delivery_statuses(): void
    {
        $handler = new MockHandler([
            new Response(201),
            new Response(410),
            new Response(307, ['Location' => 'https://other.example.test/']),
        ]);
        $keys = VAPID::createVapidKeys();
        config([
            'webpush.vapid.public_key' => $keys['publicKey'],
            'webpush.vapid.private_key' => $keys['privateKey'],
            'webpush.vapid.subject' => 'https://example.test',
            'webpush.client_options' => ['handler' => HandlerStack::create($handler)],
        ]);
        $target = [
            'endpoint' => 'https://fcm.googleapis.com/fcm/send/testing-browser',
            'keys' => ['p256dh' => VAPID::createVapidKeys()['publicKey'],
                'auth' => rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '=')],
            'contentEncoding' => 'aes128gcm',
        ];
        $sender = new SecurityPushSender;
        $payload = '{"body":"Test de notification"}';
        $this->assertSame('sent', $sender->send($target, $payload));
        $request = $handler->getLastRequest();
        $this->assertSame('high', $request->getHeaderLine('Urgency'));
        $this->assertSame('aes128gcm', $request->getHeaderLine('Content-Encoding'));
        $this->assertStringNotContainsString('Test de notification', (string) $request->getBody());
        $this->assertSame('expired', $sender->send($target, $payload));
        $this->assertSame('failed', $sender->send($target, $payload));
        $this->assertFalse(SecurityPushSender::accepts('https://outside.example.test/'));
        $this->assertFalse(SecurityPushSender::accepts('http://fcm.googleapis.com/test'));
        $this->assertTrue(SecurityPushSender::accepts('https://web.push.apple.com/Qg'));
        $this->assertTrue(SecurityPushSender::accepts('https://updates.push.services.mozilla.com/wpush/v2/a'));
    }
}
