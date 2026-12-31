<?php

namespace Tests\Feature\Admin;

use App\Mail\PrincipalNoticeMail;
use App\Models\User;
use App\Services\PrincipalDevices;
use App\Services\PrincipalFactor;
use App\Services\PrincipalNotices;
use App\Services\SecurityAlertContacts;
use App\Services\SecurityAlertDelivery;
use App\Services\SecurityPush;
use App\Services\SecurityPushSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Laravel\Socialite\Facades\Socialite;
use OTPHP\TOTP;
use Tests\TestCase;

final class PrincipalSecurityTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->freezeTime();
        config(['admin.principal_admin.email' => 'owner@example.test',
            'services.sms.driver' => 'brevo', 'services.sms.brevo_key' => 'dummy', 'mail.default' => 'array']);
        $this->owner = User::factory()->principalAdmin()->create([
            'phone' => '0639000000', 'country' => 'France', 'is_active' => true,
        ]);
        Http::preventStrayRequests();
        Http::fake(['api.brevo.com/*' => Http::response([], 201)]);
    }

    private function both(): void
    {
        SecurityAlertContacts::update($this->owner, 'request', null, null);
        preg_match('/\b[0-9]{6}\b/', Http::recorded()->last()[0]->data()['content'], $match);
        SecurityAlertContacts::update($this->owner, 'verify', 'both', $match[0]);
    }

    private function enrolled(): void
    {
        PrincipalFactor::state($this->owner);
        DB::table('principal_factors')->update(['secret' => Crypt::encryptString(TOTP::generate(secretSize: 20)->getSecret())]);
    }

    private function code(): string
    {
        return PrincipalFactor::authenticator(PrincipalFactor::state($this->owner)->secret)->at(now()->timestamp);
    }

    private function begin(): void
    {
        $this->post('/login', ['email' => $this->owner->email, 'password' => 'password'])
            ->assertRedirect(route('principal.challenge'));
        $this->assertGuest();
    }

    private function enter(bool $trust = false)
    {
        $this->begin();

        $response = $this->post(route('principal.verify'), ['factor' => $this->code(), 'trust' => $trust])
            ->assertRedirect(route('admin.dashboard'));
        $this->withCookie(PrincipalDevices::COOKIE, $response->getCookie(PrincipalDevices::COOKIE)->getValue());

        return $response;
    }

    private function startEnrollment(): void
    {
        $response = $this->post('/login', ['email' => $this->owner->email, 'password' => 'password'])
            ->assertRedirect(route('admin.dashboard'));
        $this->withCookie(PrincipalDevices::COOKIE, $response->getCookie(PrincipalDevices::COOKIE)->getValue());
        $this->assertAuthenticatedAs($this->owner);
        $this->get(route('admin.security-activity'))->assertOk()->assertSee('Activer la double authentification')
            ->assertSee('action="'.route('principal.manage').'" class="mt-2" data-session-logout', false);
        $this->post(route('principal.manage'), ['action' => 'enable', 'security_password' => 'password'])
            ->assertRedirect(route('principal.challenge'));
        $this->assertGuest();
    }

    public function test_private_ownership_proof_then_local_setup_and_single_use_recovery(): void
    {
        $this->startEnrollment();
        $this->get(route('principal.challenge'))->assertOk()->assertViewIs('principal.security')
            ->assertViewHas('mode', 'proof')->assertDontSee('owner@example.test')->assertHeader('Referrer-Policy', 'no-referrer');
        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
        $this->post(route('principal.verify'), ['action' => 'send'])->assertSessionHas('status');
        $mail = Mail::mailer()->getSymfonyTransport()->messages()->last()->getOriginalMessage();
        preg_match('/\b[0-9]{6}\b/', $mail->getTextBody(), $match);
        $this->post(route('principal.verify'), ['proof' => 'invalid'])->assertSessionHasErrors('factor');
        $this->assertGuest();
        $this->post(route('principal.verify'), ['proof' => $match[0]])->assertRedirect(route('principal.challenge'));
        $this->assertNull(PrincipalFactor::state($this->owner)->secret);
        $page = $this->get(route('principal.challenge'))->assertOk()->assertViewHas('mode', 'setup')
            ->assertSee('QR code')->assertDontSee('<script', false);
        $this->assertStringContainsString('no-store', $page->headers->get('Cache-Control'));
        $otp = TOTP::createFromSecret($page->viewData('key'));
        $response = $this->post(route('principal.verify'), ['factor' => $otp->at(now()->timestamp)])
            ->assertOk()->assertViewHas('mode', 'codes');
        $this->withCookie(PrincipalDevices::COOKIE, $response->getCookie(PrincipalDevices::COOKIE)->getValue());
        $this->assertAuthenticatedAs($this->owner);
        $this->assertCount(10, $codes = $response->viewData('codes'));
        $this->assertNotSame($otp->getSecret(), PrincipalFactor::state($this->owner)->secret);
        $this->assertStringNotContainsString($codes[0], PrincipalFactor::state($this->owner)->recovery);
        $this->get(route('principal.devices'))->assertOk()->assertDontSee($codes[0])->assertSee('Session actuelle');
        $this->post('/logout');
        $this->begin();
        $recovered = $this->post(route('principal.verify'), ['factor' => $codes[0], 'trust' => true])->assertRedirect(route('admin.dashboard'));
        $this->withCookie(PrincipalDevices::COOKIE, $recovered->getCookie(PrincipalDevices::COOKIE)->getValue());
        $this->assertSame(9, count(json_decode(PrincipalFactor::state($this->owner)->recovery)));
        $this->assertDatabaseMissing('principal_devices', ['trusted_until' => now('UTC')->addDays(30)]);
        $this->post('/logout');
        $this->begin();
        $this->post(route('principal.verify'), ['factor' => $codes[0]])->assertSessionHasErrors('factor');
        $this->assertGuest();
    }

    public function test_tool_destination_survives_the_second_factor_without_skipping_it(): void
    {
        $this->enrolled();
        $this->get(route('login', ['from_tool' => 'pdf-editor']))->assertOk();
        $this->begin();
        $this->post(route('principal.verify'), ['factor' => $this->code()])
            ->assertRedirect(route('tools.pdf-editor'));
        $this->assertAuthenticatedAs($this->owner);
    }

    public function test_expired_or_revoked_challenge_and_old_sessions_do_not_authorize_admin(): void
    {
        $this->be($this->owner)->get(route('admin.dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
        $this->enrolled();
        $this->begin();
        $this->travel(16)->minutes();
        $this->post(route('principal.verify'), ['factor' => $this->code()])->assertRedirect(route('login'));
        $this->begin();
        PrincipalDevices::revokeAll($this->owner);
        $this->get(route('principal.challenge'))->assertRedirect(route('login'));
        $this->assertGuest();
        $other = User::factory()->delegatedAdmin('view_statistics')->create();
        $this->actingAs($other)->get(route('principal.devices'))->assertForbidden();
    }

    public function test_unknown_login_alerts_both_channels_offline_and_signed_report_needs_confirmation(): void
    {
        Mail::fake();
        $this->both();
        $this->enrolled();
        $this->enter();
        $this->assertDatabaseHas('principal_notices', ['event' => 'login', 'sms_status' => 'pending']);
        $this->post('/logout');
        $this->assertGuest();
        SecurityAlertDelivery::run();
        SecurityAlertDelivery::run();
        Mail::assertSent(PrincipalNoticeMail::class, 1);
        Http::assertSentCount(2);
        $letter = Mail::sent(PrincipalNoticeMail::class)->first();
        $this->assertTrue($letter->hasTo($this->owner->email));
        $this->assertStringContainsString('Appareil non reconnu', $letter->render());
        $url = $letter->reportUrl;
        $this->assertDatabaseHas('principal_notices', ['mail_status' => 'sent', 'sms_status' => 'sent', 'payload' => null]);
        $this->get($url.'x')->assertForbidden();
        $this->get($url)->assertOk()->assertSee('Ce n’est pas moi');
        $this->assertFalse((bool) PrincipalFactor::state($this->owner)->reset_required);
        $this->travel(1)->minute();
        $this->enter();
        $this->post($url)->assertOk()->assertSee('Toutes les sessions sont fermées');
        $this->assertGuest();
        $this->assertDatabaseCount('principal_sessions', 0);
        $this->post($url)->assertStatus(410);
        $this->post('/login', ['email' => $this->owner->email, 'password' => 'password'])
            ->assertRedirect(route('password.request'));
        $this->assertGuest();
    }

    public function test_known_device_still_requires_new_code_and_reports_a_changed_browser_or_network(): void
    {
        $this->enrolled();
        $response = $this->enter(true);
        $cookie = $response->getCookie(PrincipalDevices::COOKIE);
        $this->assertTrue($cookie->isHttpOnly());
        $this->withCookie(PrincipalDevices::COOKIE, $cookie->getValue());
        $this->post('/logout');
        $this->begin();
        $this->post(route('principal.verify'), ['factor' => $this->code()])->assertSessionHasErrors('factor');
        $this->assertGuest();
        $this->travel(1)->minute();
        $response = $this->post(route('principal.verify'), ['factor' => $this->code()])->assertRedirect(route('admin.dashboard'));
        $this->assertSame(1, DB::table('principal_notices')->where('event', 'login')->count());
        $this->withCookie(PrincipalDevices::COOKIE, $response->getCookie(PrincipalDevices::COOKIE)->getValue());
        $this->post('/logout');
        $this->travel(1)->minute();
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.2'])->withHeader('User-Agent', 'Firefox Windows');
        $this->enter();
        $this->assertDatabaseCount('principal_devices', 1);
        $data = Crypt::decryptString(DB::table('principal_notices')->where('event', 'login')->latest('created_at')->value('payload'));
        $this->assertStringContainsString('Navigateur', $data);
        $this->assertStringContainsString('Adresse IP', $data);
        $this->assertStringNotContainsString('192.0.2.2', $data);
        $this->assertNull(DB::table('principal_devices')->value('trusted_until'));
    }

    public function test_bad_code_attempts_are_limited_coalesced_and_never_flashed(): void
    {
        $this->enrolled();
        $this->begin();
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('principal.verify'), ['factor' => 'invalid'])->assertSessionHasErrors('factor')
                ->assertSessionMissing('_old_input.factor');
        }
        $this->post(route('principal.verify'), ['factor' => $this->code()])->assertSessionHasErrors('factor');
        $this->assertDatabaseCount('principal_notices', 2);
        $this->assertSame(1, DB::table('principal_notices')->where('event', 'attempt')->count());
        $this->assertDatabaseHas('principal_notices', ['event' => 'password_seen']);
        $this->assertGuest();
        $this->travel(11)->minutes();
        $this->post(route('principal.verify'), ['factor' => $this->code()])->assertRedirect(route('admin.dashboard'));
    }

    public function test_verified_google_only_continues_to_mfa_without_linking_or_authenticating(): void
    {
        $driver = \Mockery::mock();
        Socialite::shouldReceive('driver')->with('google')->andReturn($driver);
        $social = (new \Laravel\Socialite\Two\User)->map(['id' => 'example', 'email' => $this->owner->email]);
        $driver->shouldReceive('user')->andReturn($social);
        $url = route('social.callback', 'google');
        $social->setRaw(['email_verified' => false]);
        $this->get($url)->assertRedirect(route('login'));
        $this->enrolled();
        $social->setRaw(['email_verified' => false]);
        $this->get($url)->assertRedirect(route('login'));
        $social->setRaw(['email_verified' => true]);
        $this->get($url)->assertRedirect(route('principal.challenge'));
        $this->assertGuest();
        $this->assertNull($this->owner->fresh()->provider_id);
        $this->post(route('principal.verify'), ['factor' => $this->code()])->assertRedirect(route('admin.dashboard'));
        $this->assertDatabaseHas('principal_sessions', ['method' => 'google']);
    }

    public function test_alert_settings_require_fresh_factor_and_the_old_recipient_is_notified(): void
    {
        Mail::fake();
        $this->both();
        $this->enrolled();
        $this->enter();
        $url = route('admin.security-activity.notifications');
        $data = ['action' => 'save', 'mode' => 'mail'];
        $this->post($url, $data)->assertSessionHasErrors('factor');
        $this->assertSame('both', SecurityAlertContacts::panel($this->owner)['mode']);
        $this->travel(1)->minute();
        $this->post($url, $data + ['factor' => $this->code()])->assertSessionHas('security_delivery_result.ok', true);
        $this->assertSame('mail', SecurityAlertContacts::panel($this->owner)['mode']);
        SecurityAlertDelivery::run();
        $this->assertDatabaseHas('principal_notices', ['event' => 'alert_change', 'sms_status' => 'sent', 'mail_status' => 'sent']);
        Http::assertSent(fn ($request) => $request['recipient'] === '262639000000' && str_contains($request['content'], 'modification des alertes'));
    }

    public function test_contact_password_and_password_reset_cannot_skip_the_second_factor(): void
    {
        $this->enrolled();
        $this->enter();
        $this->put(route('profile.update'), ['phone' => '0639000001'])->assertSessionHasErrors('factor');
        $this->assertSame('0639000000', $this->owner->fresh()->phone);
        $data = ['current_password' => 'password', 'password' => 'DifferentP2026!', 'password_confirmation' => 'DifferentP2026!'];
        $this->post(route('settings.password'), $data)->assertSessionHasErrors('factor');
        $this->travel(1)->minute();
        $this->post(route('settings.password'), $data + ['factor' => $this->code()])->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertDatabaseCount('principal_devices', 0);
        $this->assertTrue(Hash::check($data['password'], $this->owner->fresh()->password));
        $reset = ['token' => Password::createToken($this->owner->fresh()), 'email' => $this->owner->email,
            'password' => 'OtherPassword2026!', 'password_confirmation' => 'OtherPassword2026!'];
        $this->post(route('password.update'), $reset)->assertSessionHasErrors('factor');
        $this->assertTrue(Hash::check($data['password'], $this->owner->fresh()->password));
        $this->travel(1)->minute();
        $this->post(route('password.update'), $reset + ['factor' => $this->code()])->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertTrue(Hash::check($reset['password'], $this->owner->fresh()->password));
    }

    public function test_sessions_and_device_controls_are_bound_to_this_owner(): void
    {
        $this->enrolled();
        $this->enter();
        $first = session(PrincipalDevices::SESSION.'.id');
        Auth::logoutCurrentDevice();
        session()->invalidate();
        $this->withCookie(PrincipalDevices::COOKIE, 'different-browser');
        $this->travel(1)->minute();
        $this->enter();
        $id = DB::table('principal_sessions')->where('id', '!=', $first)->value('device_id');
        $this->get(route('principal.devices'))->assertOk()->assertViewHas('sessions', fn ($list) => count($list) === 2);
        foreach (['trust' => $id, 'close' => $first, 'revoke' => $id] as $action => $reference) {
            $this->travel(1)->minute();
            $response = $this->post(route('principal.manage'), ['action' => $action, 'id' => $reference, 'factor' => $this->code()])->assertRedirect();
            if ($action === 'trust') {
                $this->assertNotNull(DB::table('principal_devices')->where('id', $id)->value('trusted_until'));
                $this->withCookie(PrincipalDevices::COOKIE, $response->getCookie(PrincipalDevices::COOKIE)->getValue());
            } elseif ($action === 'close') {
                $this->assertNotNull(DB::table('principal_sessions')->where('id', $first)->value('closed_at'));
            }
        }
        $this->assertGuest();
        $this->assertDatabaseMissing('principal_devices', ['id' => $id]);
        $this->travel(1)->minute();
        $this->enter();
        $this->travel(1)->minute();
        $this->post(route('principal.manage'), ['action' => 'all', 'factor' => $this->code()])->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertDatabaseCount('principal_devices', 0);
    }

    public function test_replacing_factor_and_regenerating_codes_invalidate_the_old_ones(): void
    {
        $this->enrolled();
        $this->enter();
        $old = PrincipalFactor::state($this->owner)->secret;
        $this->travel(1)->minute();
        $codes = $this->post(route('principal.manage'), ['action' => 'codes', 'factor' => $this->code()])
            ->assertOk()->viewData('codes');
        $this->travel(1)->minute();
        $this->post(route('principal.manage'), ['action' => 'replace', 'factor' => $codes[0]])->assertRedirect(route('principal.challenge'));
        $this->assertGuest();
        $this->assertSame($old, PrincipalFactor::state($this->owner)->secret);
        $page = $this->get(route('principal.challenge'))->assertViewHas('mode', 'setup');
        $otp = TOTP::createFromSecret($page->viewData('key'));
        $response = $this->post(route('principal.verify'), ['factor' => $otp->at(now()->timestamp)])->assertOk()->assertViewHas('mode', 'codes');
        $this->withCookie(PrincipalDevices::COOKIE, $response->getCookie(PrincipalDevices::COOKIE)->getValue());
        $this->assertNotSame($old, PrincipalFactor::state($this->owner)->secret);
        $this->post('/logout');
        $this->begin();
        $this->post(route('principal.verify'), ['factor' => $codes[1]])->assertSessionHasErrors('factor');
        $this->assertGuest();
    }

    public function test_expired_confirmation_and_a_code_for_a_different_session_cannot_enroll_a_device(): void
    {
        $this->startEnrollment();
        $this->post(route('principal.verify'), ['action' => 'send'])->assertSessionHas('status');
        $mail = Mail::mailer()->getSymfonyTransport()->messages()->last()->getOriginalMessage();
        preg_match('/\b[0-9]{6}\b/', $mail->getTextBody(), $match);
        $this->post(route('principal.verify'), ['action' => 'send'])->assertSessionHasErrors('factor');
        $this->post(route('principal.verify'), ['action' => 'cancel'])->assertRedirect(route('login'));
        $this->startEnrollment();
        $this->post(route('principal.verify'), ['proof' => $match[0]])->assertSessionHasErrors('factor');
        $this->travel(2)->minutes();
        $this->post(route('principal.verify'), ['action' => 'send'])->assertSessionHas('status');
        $next = Mail::mailer()->getSymfonyTransport()->messages()->last()->getOriginalMessage();
        preg_match('/\b[0-9]{6}\b/', $next->getTextBody(), $match);
        $this->travel(11)->minutes();
        $this->post(route('principal.verify'), ['proof' => $match[0]])->assertSessionHasErrors('factor');
        $this->assertNull(PrincipalFactor::state($this->owner)->secret);
        $this->assertGuest();
    }

    public function test_expired_trust_and_change_of_country_trigger_notices_without_recording_the_full_address(): void
    {
        $this->enrolled();
        $this->withServerVariables(['REMOTE_ADDR' => '8.8.8.8']);
        $response = $this->enter(true);
        $this->assertDatabaseHas('principal_devices', ['country' => 'US', 'network' => '8.8.8.0/24']);
        $this->post('/logout');
        DB::table('principal_devices')->update(['country' => 'FR']);
        $this->withCookie(PrincipalDevices::COOKIE, $response->getCookie(PrincipalDevices::COOKIE)->getValue());
        $this->travel(1)->minute();
        $response = $this->enter(true);
        $payload = Crypt::decryptString(DB::table('principal_notices')->where('event', 'login')->latest('created_at')->value('payload'));
        $this->assertStringContainsString('Changement de pays', $payload);
        $this->assertStringNotContainsString('8.8.8.8', $payload);
        $this->post('/logout');
        $this->withCookie(PrincipalDevices::COOKIE, $response->getCookie(PrincipalDevices::COOKIE)->getValue());
        $this->travel(31)->days();
        $this->enter();
        $this->assertSame(3, DB::table('principal_notices')->where('event', 'login')->count());
        $this->assertDatabaseHas('principal_notices', ['event' => 'password_seen', 'mail_status' => 'combined']);
    }

    private function pushSetup(): array
    {
        config(['webpush.vapid.public_key' => 'public-test', 'webpush.vapid.private_key' => 'private-test']);
        $this->smartLogin();
        $this->enterFromKnownDevice();
        $this->withCredentials();
        $encode = fn ($bytes) => rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');

        return [
            'action' => 'enable', 'factor' => $this->code(),
            'subscription' => ['endpoint' => 'https://fcm.googleapis.com/fcm/send/testing-browser',
                'keys' => ['p256dh' => $encode("\x04".str_repeat('x', 64)), 'auth' => $encode(str_repeat('a', 16))]],
        ];
    }

    private function enterFromKnownDevice(): void
    {
        $result = $this->post('/login', ['email' => $this->owner->email, 'password' => 'password'])
            ->assertRedirect(route('admin.dashboard'));
        $this->withCookie(PrincipalDevices::COOKIE, $result->getCookie(PrincipalDevices::COOKIE)->getValue());
    }

    public function test_security_push_is_private_separate_from_general_push_and_requires_a_new_factor(): void
    {
        $request = $this->pushSetup();
        $route = route('admin.security-activity.push');
        $this->get(route('admin.security-activity'))->assertOk()->assertSee('Activer sur cet appareil');
        $this->postJson($route, ['factor' => 'wrong'] + $request)->assertUnprocessable();
        $invalid = $request;
        $invalid['subscription']['endpoint'] = 'https://outside.example.test/not-a-browser';
        $this->postJson($route, $invalid)->assertUnprocessable();
        $this->assertDatabaseCount('principal_push_devices', 0);
        $this->postJson($route, $request)->assertOk()->assertJson(['status' => 'enabled']);
        $entry = DB::table('principal_push_devices')->sole();
        $this->assertStringNotContainsString('testing-browser', $entry->subscription);
        $this->assertDatabaseCount('push_subscriptions', 0);
        $this->get(route('admin.security-activity'))->assertOk()->assertSee('Activées ici')
            ->assertDontSee('private-test')->assertDontSee('testing-browser');
        $this->mock(SecurityPushSender::class)->shouldReceive('send')->once()
            ->withArgs(fn ($target, $payload) => $target['endpoint'] === $request['subscription']['endpoint']
                && str_contains($payload, 'Test réussi'))->andReturn('sent');
        $this->postJson($route, ['action' => 'test'])->assertOk();
        $this->postJson($route, ['action' => 'disable', 'device' => $entry->device_id, 'factor' => $this->code()])
            ->assertUnprocessable();
        $this->travel(1)->minute();
        $this->postJson($route, ['action' => 'disable', 'device' => $entry->device_id, 'factor' => $this->code()])
            ->assertOk()->assertJson(['status' => 'disabled']);
        $this->assertDatabaseCount('principal_push_devices', 0);
        $this->actingAs(User::factory()->delegatedAdmin('view_security_activity')->create())
            ->postJson($route, $request)->assertForbidden();
    }

    public function test_offline_push_on_valid_password_works_without_sms_and_expires_independently(): void
    {
        Mail::fake();
        $this->both();
        $request = $this->pushSetup();
        $route = route('admin.security-activity.push');
        $this->postJson($route, $request)->assertOk();
        $this->post('/logout');
        $this->assertGuest();
        SecurityAlertDelivery::run();
        for ($i = 0; $i < 4; $i++) {
            PrincipalNotices::record($this->owner, 'login');
        }
        $this->mock(SecurityPushSender::class, function ($sender) {
            $sender->shouldReceive('send')->times(4)->andReturn('sent');
            $sender->shouldReceive('send')->once()->withArgs(function ($target, $payload) {
                return str_contains($payload, 'Mot de passe accepté') && ! str_contains($payload, 'example.test')
                    && ! str_contains($payload, 'http') && ! str_contains($payload, '127.0.');
            })->andReturn('sent');
            $sender->shouldReceive('send')->once()->andReturn('expired');
        });
        SecurityAlertDelivery::run();
        $this->artisan('security:deliver-push')->assertSuccessful();
        $this->assertSame(5, SecurityAlertDelivery::smsUsed($this->owner->id));
        $this->withCookie(PrincipalDevices::COOKIE, 'new-device');
        $this->begin();
        $this->assertGuest();
        $this->artisan('security:deliver-push')->assertSuccessful();
        SecurityAlertDelivery::run();
        $this->assertDatabaseHas('principal_notices', ['event' => 'password_seen', 'mail_status' => 'sent',
            'sms_status' => 'quota', 'push_status' => 'sent']);
        SecurityPush::drain($this->owner);
        PrincipalNotices::record($this->owner, 'attempt');
        SecurityPush::drain($this->owner);
        $this->assertDatabaseHas('principal_notices', ['event' => 'attempt', 'push_status' => 'failed']);
        $this->assertDatabaseCount('principal_push_devices', 0);
        $this->assertDatabaseCount('principal_devices', 1);
    }

    public function test_failed_push_never_prevents_delivery_and_revocation_removes_the_subscription(): void
    {
        $this->both();
        Mail::fake();
        $request = $this->pushSetup();
        $this->postJson(route('admin.security-activity.push'), $request)->assertOk();
        $this->mock(SecurityPushSender::class)->shouldReceive('send')->once()->andThrow(new \RuntimeException('offline'));
        PrincipalNotices::record($this->owner, 'login');
        SecurityPush::drain($this->owner);
        SecurityAlertDelivery::run();
        $this->assertDatabaseHas('principal_notices', ['event' => 'login', 'push_status' => 'failed',
            'sms_status' => 'sent', 'mail_status' => 'sent']);
        PrincipalDevices::revokeAll($this->owner);
        $this->assertDatabaseCount('principal_push_devices', 0);
    }

    public function test_unknown_valid_password_warns_even_when_the_visitor_walks_away(): void
    {
        Mail::fake();
        $this->both();
        $this->enrolled();
        DB::table('principal_factors')->update(['smart' => true]);
        $this->post('/login', ['email' => $this->owner->email, 'password' => 'incorrect'])->assertSessionHasErrors('email');
        $this->assertDatabaseCount('principal_notices', 0);
        $this->begin();
        $this->assertDatabaseHas('principal_notices', ['event' => 'password_seen', 'sms_status' => 'pending']);
        $this->post(route('principal.verify'), ['action' => 'cancel']);
        $this->begin();
        $this->assertGuest();
        $this->assertDatabaseCount('principal_sessions', 0);
        $this->assertDatabaseCount('principal_notices', 1);
        SecurityAlertDelivery::run();
        Mail::assertSent(PrincipalNoticeMail::class, 1);
        $letter = Mail::sent(PrincipalNoticeMail::class)->first();
        $this->assertStringContainsString('bloque encore', $letter->render());
        $this->assertNotNull($letter->reportUrl);
        Http::assertSentCount(2);
        $this->travel(6)->minutes();
        $this->enter(true);
        SecurityAlertDelivery::run();
        Mail::assertSent(PrincipalNoticeMail::class, 2);
        Http::assertSentCount(3);
        $this->assertDatabaseHas('principal_notices', ['event' => 'login', 'sms_status' => 'sent']);
        $this->assertDatabaseHas('principal_notices', ['event' => 'password_seen', 'sms_status' => 'combined']);
        $this->post('/logout');
        $this->post('/login', ['email' => $this->owner->email, 'password' => 'password'])->assertRedirect(route('admin.dashboard'));
        $this->assertDatabaseCount('principal_notices', 3);
    }

    public function test_daily_reserve_survives_settings_changes_and_preserves_a_final_slot_for_actual_access(): void
    {
        $this->both();
        Mail::fake();
        foreach (['key_added', 'factor', 'smart_on', 'alert_change', 'contact'] as $name) {
            PrincipalNotices::record($this->owner, $name);
            SecurityAlertDelivery::run();
        }
        $this->assertSame(3, SecurityAlertDelivery::smsUsed($this->owner->id));
        $this->assertDatabaseHas('principal_notices', ['event' => 'alert_change', 'sms_status' => 'reserved']);
        foreach (['password_seen', 'attempt', 'login', 'login'] as $name) {
            PrincipalNotices::record($this->owner, $name);
            SecurityAlertDelivery::run();
        }
        $this->assertDatabaseHas('principal_notices', ['event' => 'password_seen', 'sms_status' => 'sent']);
        $this->assertDatabaseHas('principal_notices', ['event' => 'attempt', 'sms_status' => 'reserved']);
        $this->assertDatabaseHas('principal_notices', ['event' => 'login', 'sms_status' => 'sent']);
        $this->assertDatabaseHas('principal_notices', ['event' => 'login', 'sms_status' => 'quota']);
        Mail::assertSent(PrincipalNoticeMail::class, 9);
        Http::assertSentCount(6);
        $this->assertSame(5, SecurityAlertDelivery::smsUsed($this->owner->id));
        $this->travel(24)->hours();
        $this->assertSame(0, SecurityAlertDelivery::smsUsed($this->owner->id));
    }

    public function test_security_sms_window_counts_delayed_handoffs_and_earlier_alerts_across_queues(): void
    {
        $this->both();
        Mail::fake();
        $now = now('UTC');
        DB::table('security_alert_deliveries')->insert([
            'user_id' => $this->owner->id, 'kinds' => '["account"]', 'occurred_at' => $now->copy()->subHours(23),
            'sms_status' => 'sent', 'mail_status' => 'sent', 'created_at' => $now->copy()->subHours(23),
        ]);
        PrincipalNotices::record($this->owner, 'login');
        DB::table('principal_notices')->update(['created_at' => $now->copy()->subHours(25)]);
        SecurityAlertDelivery::run();
        $panel = SecurityAlertContacts::panel($this->owner);
        $this->assertSame(2, $panel['used']);
        $this->assertTrue($panel['next']->eq($now->copy()->startOfSecond()->addHour()));
        $this->travel(61)->minutes();
        $this->assertSame(1, SecurityAlertDelivery::smsUsed($this->owner->id));
        $this->travel(23)->hours();
        $this->assertSame(0, SecurityAlertDelivery::smsUsed($this->owner->id));
    }

    public function test_sms_budget_is_shared_and_an_expired_emergency_link_cannot_lock_the_account(): void
    {
        $this->both();
        Mail::fake();
        for ($i = 0; $i < 6; $i++) {
            PrincipalNotices::record($this->owner, 'login');
        }
        SecurityAlertDelivery::run();
        $this->assertSame(5, SecurityAlertDelivery::smsUsed($this->owner->id));
        Http::assertSentCount(6); // One verification message plus five alerts.
        Mail::assertSent(PrincipalNoticeMail::class, 6);
        $this->assertDatabaseHas('principal_notices', ['sms_status' => 'quota', 'mail_status' => 'sent']);
        $url = Mail::sent(PrincipalNoticeMail::class)->first()->reportUrl;
        $this->travel(25)->hours();
        $this->post($url)->assertForbidden();
        $this->assertSame(0, SecurityAlertDelivery::smsUsed($this->owner->id));
    }

    public function test_unavailable_email_retries_without_duplicating_sms_then_erases_recipient_data(): void
    {
        $this->both();
        PrincipalNotices::record($this->owner, 'login');
        Mail::shouldReceive('to')->times(3)->andThrow(new \RuntimeException('simulated outage'));
        SecurityAlertDelivery::run();
        $this->assertDatabaseHas('principal_notices', ['mail_status' => 'pending', 'sms_status' => 'sent', 'attempts' => 1]);
        $this->travel(2)->minutes();
        SecurityAlertDelivery::run();
        $this->travel(10)->minutes();
        SecurityAlertDelivery::run();
        $this->assertDatabaseHas('principal_notices', ['mail_status' => 'failed', 'sms_status' => 'sent', 'payload' => null, 'attempts' => 3]);
        Http::assertSentCount(2);
    }

    public function test_active_session_also_requires_its_rotating_browser_cookie(): void
    {
        $this->enrolled();
        $this->enter(true);
        $this->get(route('principal.devices'))->assertOk();
        $this->withCookie(PrincipalDevices::COOKIE, 'other-device')->getJson(route('principal.devices'))->assertUnauthorized();
        $this->assertGuest();
        $this->assertDatabaseHas('principal_notices', ['event' => 'session']);
        $this->assertSame(0, DB::table('principal_sessions')->whereNull('closed_at')->count());
    }

    public function test_switch_in_admin_needs_password_and_fresh_second_factor_then_revokes_everything(): void
    {
        $this->both();
        $this->enrolled();
        PrincipalFactor::newCodes($this->owner);
        $this->enter(true);
        $this->get(route('admin.security-activity'))->assertOk()->assertSee('Désactiver la double authentification');
        $manage = route('principal.manage');
        $this->travel(1)->minute();
        $this->post($manage, ['action' => 'disable', 'security_password' => 'incorrect', 'factor' => $this->code()])
            ->assertSessionHasErrors('factor')->assertSessionMissing('_old_input.security_password');
        $this->assertDatabaseHas('principal_notices', ['event' => 'disable_request']);
        $this->post($manage, ['action' => 'disable', 'security_password' => 'password'])->assertSessionHasErrors('factor');
        $this->assertTrue(PrincipalFactor::enabled($this->owner));
        $this->post($manage, ['action' => 'disable', 'security_password' => 'password', 'factor' => $this->code()])
            ->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertDatabaseCount('principal_devices', 0);
        $this->assertDatabaseCount('principal_sessions', 0);
        $this->assertDatabaseHas('principal_factors', ['secret' => null, 'recovery' => null, 'enrolled_at' => null]);
        $this->assertDatabaseHas('principal_notices', ['event' => 'disabled', 'sms_status' => 'pending', 'mail_status' => 'pending']);
        $this->assertSame('both', SecurityAlertContacts::panel($this->owner)['mode']);
        $this->startEnrollment();
    }

    private function smartLogin(): void
    {
        $this->enrolled();
        DB::table('principal_factors')->where('user_id', $this->owner->id)->update(['smart' => true]);
        $this->enter(true);
        $this->post('/logout');
        $this->travel(1)->minute();
    }

    public function test_smart_access_requires_opt_in_and_does_not_extend_or_reuse_a_device_token(): void
    {
        $this->enrolled();
        $this->enter(true);
        $this->travel(1)->minute();
        $mode = ['action' => 'mode', 'protection' => 'smart', 'trust' => '1', 'security_password' => 'password'];
        $this->post(route('principal.manage'), $mode)->assertSessionHasErrors('factor');
        $this->assertFalse((bool) PrincipalFactor::state($this->owner)->smart);
        $response = $this->post(route('principal.manage'), $mode + ['factor' => $this->code()])->assertRedirect(route('principal.devices'));
        $this->withCookie(PrincipalDevices::COOKIE, $response->getCookie(PrincipalDevices::COOKIE)->getValue());
        $this->assertDatabaseHas('principal_notices', ['event' => 'smart_on']);
        $before = DB::table('principal_devices')->sole();
        $this->post('/logout');
        $this->travel(1)->day();
        $response = $this->post('/login', ['email' => $this->owner->email, 'password' => 'password'])
            ->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($this->owner);
        $after = DB::table('principal_devices')->sole();
        $this->assertNotSame($before->fingerprint, $after->fingerprint);
        $this->assertSame($before->trusted_until, $after->trusted_until);
        $this->post('/logout');
        $this->begin(); // Still sending the old browser token.
        $this->withCookie(PrincipalDevices::COOKIE, $response->getCookie(PrincipalDevices::COOKIE)->getValue());
        $this->travel(30)->days();
        $this->begin();
    }

    public function test_smart_login_survives_ip_changes_only_until_the_original_deadline(): void
    {
        config(['admin.railway_edge' => true]);
        $this->withHeader('User-Agent', 'Chrome/134 Windows')->withHeader('X-Real-IP', '8.8.8.8');
        $this->smartLogin();
        $original = DB::table('principal_devices')->sole();
        $until = now('UTC')->startOfSecond()->subMinute()->addDays(30);
        $this->assertSame($until->toDateTimeString(), $original->trusted_until);
        $last = $original;
        foreach (['8.8.4.4', '2001:4860:4860::8888', '8.8.8.8'] as $i => $ip) {
            $this->travelTo($i === 2 ? $until->copy()->subSecond() : now()->addDay());
            $response = $this->withHeader('X-Real-IP', $ip)
                ->post('/login', ['email' => $this->owner->email, 'password' => 'password'])
                ->assertRedirect(route('admin.dashboard'));
            $this->assertAuthenticatedAs($this->owner);
            $device = DB::table('principal_devices')->sole();
            $this->assertSame($original->id, $device->id);
            $this->assertSame($original->trusted_until, $device->trusted_until);
            $this->assertNotSame($last->ip_hash, $device->ip_hash);
            $this->assertNotSame($last->fingerprint, $device->fingerprint);
            $this->assertDatabaseHas('principal_sessions', [
                'id' => session(PrincipalDevices::SESSION.'.id'), 'verification_reason' => 'ip_changed',
            ]);
            $this->withCookie(PrincipalDevices::COOKIE, $response->getCookie(PrincipalDevices::COOKIE)->getValue());
            $this->get(route('principal.devices'))->assertOk()->assertDontSee($ip)
                ->assertSee('Appareil reconnu malgré le changement d’adresse IP')->assertSee('Temps restant');
            $this->post('/logout');
            $last = $device;
        }
        $this->assertSame(3, DB::table('principal_notices')->where('event', 'recognized_ip')->count());
        $this->assertSame(1, DB::table('principal_notices')->where('event', 'password_seen')->count());
        $this->travelTo($until);
        $this->begin();
        $this->assertSame('expired', session('principal_challenge.reason'));
        $this->get(route('principal.challenge'))->assertOk()->assertSee('Les 30 jours de reconnaissance');
    }

    public function test_device_names_need_fresh_verification_and_never_change_trust_or_leak_to_guests(): void
    {
        $this->enrolled();
        DB::table('principal_factors')->update(['smart' => true]);
        $this->enter(true);
        $device = DB::table('principal_devices')->sole();
        $url = route('principal.manage');
        $input = ['action' => 'rename', 'id' => $device->id];
        $this->travel(1)->minute();
        foreach (['<script>', str_repeat('a', 49), "abc\u{202e}def", ['oops']] as $invalid) {
            $this->post($url, $input + ['label' => $invalid])->assertSessionHasErrors('label');
        }
        $this->post($url, $input + ['label' => 'Bureau'])->assertSessionHasErrors('factor');
        $this->assertNull(DB::table('principal_devices')->value('label'));
        $this->post($url, $input + ['label' => 'PC du bureau', 'factor' => $this->code()])->assertRedirect(route('principal.devices'));
        $this->get(route('principal.devices'))->assertOk()->assertSee('PC du bureau')->assertSee('Renommer')
            ->assertSee('Reconnu jusqu’au')->assertSee('Cet appareil')->assertSee('Connexions récentes')
            ->assertDontSee($device->fingerprint)->assertDontSee($device->ip_hash);
        $after = DB::table('principal_devices')->sole();
        $this->assertSame($device->trusted_until, $after->trusted_until);
        $this->assertSame($device->fingerprint, $after->fingerprint);
        $this->assertSame($device->updated_at, $after->updated_at);
        $this->post('/logout');
        $this->withCookie(PrincipalDevices::COOKIE, 'another-browser');
        $this->begin();
        $this->get(route('principal.challenge'))->assertOk()->assertSee('Ce navigateur n’est pas reconnu')
            ->assertDontSee('PC du bureau');
    }

    public function test_revoking_one_device_blocks_its_return_and_leaves_the_other_one_recognized(): void
    {
        $this->enrolled();
        DB::table('principal_factors')->update(['smart' => true]);
        $this->withServerVariables(['REMOTE_ADDR' => '8.8.8.8'])->withHeader('User-Agent', 'Chrome/134 Windows');
        $original = $this->enter(true)->getCookie(PrincipalDevices::COOKIE)->getValue();
        $other = DB::table('principal_devices')->sole();
        Auth::logoutCurrentDevice();
        session()->invalidate();
        $this->withCookie(PrincipalDevices::COOKIE, 'different-browser');
        $this->travel(1)->minute();
        $current = $this->enter(true)->getCookie(PrincipalDevices::COOKIE)->getValue();
        $this->travel(1)->minute();
        $this->post(route('principal.manage'), ['action' => 'revoke', 'id' => $other->id, 'factor' => $this->code()])
            ->assertRedirect(route('principal.devices'));
        $this->assertDatabaseMissing('principal_devices', ['id' => $other->id]);
        $this->assertDatabaseMissing('principal_sessions', ['device_id' => $other->id]);
        $this->get(route('principal.devices'))->assertOk();
        $this->post('/logout');
        $this->withCookie(PrincipalDevices::COOKIE, $original)->withServerVariables(['REMOTE_ADDR' => '8.8.4.4']);
        $this->begin();
        $this->assertSame('unknown', session('principal_challenge.reason'));
        $this->withCookie(PrincipalDevices::COOKIE, $current)
            ->post('/login', ['email' => $this->owner->email, 'password' => 'password'])
            ->assertRedirect(route('admin.dashboard'));
        $this->assertDatabaseCount('principal_devices', 1);
    }

    public function test_trust_from_settings_rotates_the_cookie_and_uses_the_current_network(): void
    {
        $this->enrolled();
        DB::table('principal_factors')->update(['smart' => true]);
        $this->withHeader('User-Agent', 'Chrome/134 Windows');
        $old = $this->enter()->getCookie(PrincipalDevices::COOKIE)->getValue();
        $this->travel(45)->minutes();
        $this->withServerVariables(['REMOTE_ADDR' => '8.8.8.8']);
        $response = $this->post(route('principal.manage'), [
            'action' => 'trust', 'id' => DB::table('principal_devices')->value('id'), 'factor' => $this->code(),
        ])->assertRedirect(route('principal.devices'));
        $token = $response->getCookie(PrincipalDevices::COOKIE)->getValue();
        $this->assertNotSame($old, $token);
        $this->assertDatabaseHas('principal_devices', ['trusted_until' => now('UTC')->addDays(30), 'country' => 'US']);
        $this->withCookie(PrincipalDevices::COOKIE, $token)->post('/logout');
        $this->withCookie(PrincipalDevices::COOKIE, $old);
        $this->begin();
        $this->withCookie(PrincipalDevices::COOKIE, $token)->withServerVariables(['REMOTE_ADDR' => '8.8.4.4'])
            ->post('/login', ['email' => $this->owner->email, 'password' => 'password'])
            ->assertRedirect(route('admin.dashboard'));
    }

    public function test_changed_ip_does_not_override_origin_browser_country_or_failure_checks(): void
    {
        config(['admin.railway_edge' => true]);
        $this->withHeader('User-Agent', 'Chrome/134 Windows')->withHeader('X-Real-IP', '8.8.8.8');
        $this->smartLogin();
        $this->flushHeaders();
        $this->withHeader('User-Agent', 'Chrome/134 Windows')->withServerVariables(['REMOTE_ADDR' => '8.8.8.8']);
        $this->begin();
        $this->assertSame('source', session('principal_challenge.reason'));
        $this->withHeader('X-Real-IP', '192.0.2.31');
        $this->begin();
        $this->assertSame('location', session('principal_challenge.reason'));
        $this->withHeader('X-Real-IP', '8.8.4.4')->withHeader('User-Agent', 'Chrome/134 Android');
        $this->begin();
        $this->assertSame('browser', session('principal_challenge.reason'));
        $this->withHeader('User-Agent', 'Chrome/134 Windows');
        DB::table('principal_devices')->update(['country' => 'FR']);
        $this->begin();
        $this->assertSame('country', session('principal_challenge.reason'));
        $this->get(route('principal.challenge'))->assertOk()->assertSee('Le pays estimé a changé')
            ->assertDontSee('8.8.4.4')->assertDontSee('8.8.8.8');
        DB::table('principal_devices')->update(['country' => 'US']);
        for ($i = 0; $i < 3; $i++) {
            $this->post('/login', ['email' => $this->owner->email, 'password' => 'incorrect'])->assertSessionHasErrors('email');
        }
        $this->begin();
        $this->assertSame('failures', session('principal_challenge.reason'));
        $this->assertDatabaseCount('principal_sessions', 1);
        $this->assertDatabaseMissing('principal_notices', ['event' => 'recognized_ip']);
    }

    public function test_switching_networks_with_an_unidentifiable_browser_still_requires_verification(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '8.8.8.8'])->withHeader('User-Agent', 'Unknown');
        $this->smartLogin();
        $this->withServerVariables(['REMOTE_ADDR' => '8.8.4.4']);
        $this->begin();
        $this->assertSame('browser_unknown', session('principal_challenge.reason'));
        $this->get(route('principal.challenge'))->assertOk()->assertSee('confirmer le navigateur');
    }

    public function test_unknown_location_browser_country_or_recent_failures_reinstate_the_challenge(): void
    {
        $this->withHeader('User-Agent', 'Chrome/134 Windows');
        $this->smartLogin();
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.57']);
        $this->begin();
        $this->assertSame('location', session('principal_challenge.reason'));
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])->withHeader('User-Agent', 'Firefox Windows');
        $this->begin();
        $this->assertSame('browser', session('principal_challenge.reason'));
        $this->withHeader('User-Agent', 'Chrome/134 Windows');
        DB::table('principal_devices')->update(['country' => 'FR']);
        $this->begin();
        DB::table('principal_devices')->update(['country' => null]);
        for ($i = 0; $i < 3; $i++) {
            $this->post('/login', ['email' => $this->owner->email, 'password' => 'incorrect'])->assertSessionHasErrors('email');
        }
        $this->begin();
        $this->get(route('principal.challenge'))->assertOk()->assertSee('ont échoué récemment');
        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
    }

    public function test_smart_mode_does_not_skip_sensitive_actions_and_can_be_switched_back_without_reenrollment(): void
    {
        $this->smartLogin();
        $response = $this->post('/login', ['email' => $this->owner->email, 'password' => 'password'])
            ->assertRedirect(route('admin.dashboard'));
        $this->withCookie(PrincipalDevices::COOKIE, $response->getCookie(PrincipalDevices::COOKIE)->getValue());
        $this->get(route('principal.devices'))->assertOk()->assertSee('Empreinte et clés d’accès');
        $this->post(route('principal.manage'), ['action' => 'codes'])->assertSessionHasErrors('factor');
        $this->post(route('principal.manage'), [
            'action' => 'mode', 'protection' => 'always', 'security_password' => 'password', 'factor' => $this->code(),
        ])->assertRedirect(route('principal.devices'));
        $this->assertFalse((bool) PrincipalFactor::state($this->owner)->smart);
        $this->assertNull(DB::table('principal_devices')->value('trusted_until'));
        $this->assertDatabaseHas('principal_notices', ['event' => 'smart_off']);
        $this->post('/logout');
        $this->begin();
    }

    public function test_verified_google_respects_the_same_browser_and_network_rules(): void
    {
        $this->withHeader('User-Agent', 'Chrome/134 Windows')->withServerVariables(['REMOTE_ADDR' => '8.8.8.8']);
        $this->smartLogin();
        $driver = \Mockery::mock();
        Socialite::shouldReceive('driver')->with('google')->andReturn($driver);
        $social = (new \Laravel\Socialite\Two\User)->map(['id' => 'example', 'email' => $this->owner->email]);
        $social->setRaw(['email_verified' => true]);
        $driver->shouldReceive('user')->andReturn($social);
        $url = route('social.callback', 'google');
        $response = $this->get($url)->assertRedirect(route('admin.dashboard'));
        $this->withCookie(PrincipalDevices::COOKIE, $response->getCookie(PrincipalDevices::COOKIE)->getValue());
        $this->post('/logout');
        $response = $this->withServerVariables(['REMOTE_ADDR' => '8.8.4.4'])->get($url)->assertRedirect(route('admin.dashboard'));
        $this->withCookie(PrincipalDevices::COOKIE, $response->getCookie(PrincipalDevices::COOKIE)->getValue());
        $this->assertDatabaseHas('principal_sessions', ['method' => 'google', 'verification_reason' => 'ip_changed']);
        $this->post('/logout');
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.31'])->get($url)->assertRedirect(route('principal.challenge'));
        $this->assertGuest();
        $this->assertNull($this->owner->fresh()->provider_id);
    }

    private function keyClient(): void
    {
        config(['app.url' => 'http://localhost']);
        $this->withCredentials()->withHeader('Origin', 'http://localhost');
    }

    public function test_passkey_requests_are_same_origin_fresh_single_use_and_hide_member_information(): void
    {
        $this->keyClient();
        $options = 'http://localhost/securite/cle/options';
        $verify = 'http://localhost/securite/cle/verification';
        $this->postJson($options, ['purpose' => 'login'], ['Origin' => 'https://other.example'])->assertForbidden();
        $this->postJson($options, ['purpose' => 'register'])->assertForbidden();
        $this->postJson($options, ['purpose' => 'second'])->assertForbidden();
        $first = $this->postJson($options, ['purpose' => 'login'])->assertOk()
            ->assertJsonPath('userVerification', 'required')->assertJsonPath('rpId', 'localhost')
            ->assertDontSee('owner@example.test')->assertJsonMissingPath('user')->json('challenge');
        $this->assertNotEmpty($first);
        $input = ['purpose' => 'login', 'credential' => ['id' => 'unknown']];
        $this->postJson($verify, $input)->assertUnprocessable()->assertSessionMissing('principal_key_request');
        $this->postJson($verify, $input)->assertUnprocessable();
        $this->assertNotSame($first, $this->postJson($options, ['purpose' => 'login'])->assertOk()->json('challenge'));
        $this->travel(3)->minutes();
        $this->postJson($verify, $input)->assertUnprocessable();
        $this->assertGuest();
        $this->assertDatabaseCount('principal_passkeys', 0);
    }

    public function test_registration_requires_a_fresh_code_and_password_and_rejects_an_invalid_credential(): void
    {
        $this->enrolled();
        $this->enter();
        $this->keyClient();
        $options = 'http://localhost/securite/cle/options';
        $input = ['purpose' => 'register', 'label' => 'Mon téléphone'];
        $this->postJson($options, $input)->assertUnprocessable();
        $input['security_password'] = 'password';
        $this->postJson($options, $input + ['factor' => $this->code()])->assertUnprocessable();
        $this->travel(1)->minute();
        $this->postJson($options, $input + ['factor' => $this->code()])->assertOk()
            ->assertJsonPath('authenticatorSelection.residentKey', 'required')
            ->assertJsonPath('authenticatorSelection.userVerification', 'required')->assertJsonPath('rp.id', 'localhost');
        $this->postJson('http://localhost/securite/cle/verification', [
            'purpose' => 'register', 'credential' => ['id' => 'invalid'],
        ])->assertUnprocessable();
        $this->assertDatabaseCount('principal_passkeys', 0);
    }

    public function test_revoking_a_key_requires_confirmation_and_closes_the_owners_sessions(): void
    {
        $this->enrolled();
        $this->enter(true);
        $id = (string) \Illuminate\Support\Str::uuid();
        DB::table('principal_passkeys')->insert([
            'id' => $id, 'user_id' => $this->owner->id, 'credential_hash' => hash('sha256', $id),
            'credential' => 'dummy', 'label' => 'Mon téléphone',
        ]);
        $this->get(route('principal.devices'))->assertOk()->assertSee('Mon téléphone');
        $input = ['action' => 'remove_key', 'id' => $id, 'security_password' => 'password'];
        $this->post(route('principal.manage'), $input)->assertSessionHasErrors('factor');
        $this->assertDatabaseCount('principal_passkeys', 1);
        $this->travel(1)->minute();
        $this->post(route('principal.manage'), $input + ['factor' => $this->code()])->assertRedirect(route('login'));
        $this->assertDatabaseCount('principal_passkeys', 0);
        $this->assertDatabaseCount('principal_devices', 0);
        $this->assertDatabaseHas('principal_notices', ['event' => 'key_removed']);
        $this->assertGuest();
    }

    public function test_virtual_authenticator_signs_in_on_a_familiar_browser_and_cannot_supply_both_factors(): void
    {
        // Chrome CTAP2 virtual authenticator, localhost only. Public responses, no private key.
        // Replace only the unpredictable test challenge in this session to replay the recorded responses.
        $sample = json_decode(file_get_contents(base_path('tests/fixtures/principal-virtual-passkey.json')), true, flags: JSON_THROW_ON_ERROR);
        $this->enrolled();
        $origin = 'http://localhost:19090';
        config(['app.url' => $origin, 'app.key' => 'local-virtual-credential-only']);
        DB::table('principal_factors')->where('user_id', $this->owner->id)->update(['smart' => true]);
        $this->enter(true);
        $this->travel(1)->minute();
        $this->withCredentials()->withHeader('Origin', $origin);
        $options = $origin.'/securite/cle/options';
        $verify = $origin.'/securite/cle/verification';
        $this->postJson($options, [
            'purpose' => 'register', 'label' => 'Chrome virtuel', 'security_password' => 'password', 'factor' => $this->code(),
        ])->assertOk();
        $transcript = function (string $letter) {
            $this->withSession(['principal_key_request.challenge' => str_repeat($letter, 48)]);
            $this->withCookie(config('session.cookie'), session()->getId());
            session()->save();
        };
        $transcript('a');
        $this->postJson($verify, ['purpose' => 'register', 'credential' => $sample['registration']])->assertOk();
        $this->assertDatabaseHas('principal_notices', ['event' => 'key_added']);
        $this->post('/logout');
        $this->postJson($options, ['purpose' => 'login'])->assertOk();
        $input = ['purpose' => 'login', 'credential' => $sample['first']];
        $this->postJson($verify, $input)->assertUnprocessable(); // Different challenge.
        $this->assertGuest();
        $this->postJson($options, ['purpose' => 'login'])->assertOk();
        $transcript('b');
        $response = $this->postJson($verify, $input)->assertOk();
        $this->withCookie(PrincipalDevices::COOKIE, $response->getCookie(PrincipalDevices::COOKIE)->getValue());
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->assertAuthenticatedAs($this->owner);
        $this->assertDatabaseHas('principal_sessions', ['method' => 'passkey', 'closed_at' => null]);
        $this->post('/logout');
        $this->withCookie(PrincipalDevices::COOKIE, 'new-browser');
        $this->postJson($options, ['purpose' => 'login'])->assertOk();
        $transcript('c');
        $this->postJson($verify, ['purpose' => 'login', 'credential' => $sample['return']])->assertOk();
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->assertGuest();
        $this->get(route('principal.challenge'))->assertOk()->assertViewHas('offerKey', false);
        $this->postJson($options, ['purpose' => 'second'])->assertForbidden();
    }

    public function test_password_only_mode_still_alerts_and_does_not_allow_an_unconfirmed_settings_change(): void
    {
        $this->both();
        $response = $this->post('/login', ['email' => $this->owner->email, 'password' => 'password'])
            ->assertRedirect(route('admin.dashboard'));
        $this->withCookie(PrincipalDevices::COOKIE, $response->getCookie(PrincipalDevices::COOKIE)->getValue());
        $this->get(route('principal.devices'))->assertOk()->assertSee('Désactivée')->assertDontSee('Renouveler les codes');
        $this->assertDatabaseHas('principal_notices', ['event' => 'login', 'sms_status' => 'pending', 'mail_status' => 'pending']);
        $this->post(route('principal.manage'), ['action' => 'enable'])->assertSessionHasErrors('factor');
        $this->post(route('principal.manage'), ['action' => 'replace'])->assertStatus(409);
        $data = ['action' => 'save', 'mode' => 'mail'];
        $this->post(route('admin.security-activity.notifications'), $data)->assertSessionHasErrors('factor');
        $this->assertSame('both', SecurityAlertContacts::panel($this->owner)['mode']);
        $this->post(route('admin.security-activity.notifications'), $data + ['security_password' => 'password'])
            ->assertSessionHas('security_delivery_result.ok', true);
        $this->assertSame('mail', SecurityAlertContacts::panel($this->owner)['mode']);
    }
}
