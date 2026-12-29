<?php

namespace Tests\Feature\Admin;

use App\Mail\SecurityAlertMail;
use App\Models\User;
use App\Services\SecurityAlertContacts;
use App\Services\SecurityAlertDelivery;
use App\Services\SecurityAlertSimulation;
use App\Support\AccountSecurityActivity;
use App\Support\RobotSurge;
use App\Support\SecurityAlerts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class SecurityAlertDeliveryTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private string $endpoint;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->freezeTime();
        config(['admin.principal_admin.email' => 'owner@example.test',
            'services.sms.driver' => 'brevo', 'services.sms.brevo_key' => 'dummy']);
        $this->owner = User::factory()->principalAdmin()->create([
            'phone' => '0639000000', 'country' => 'France', 'is_active' => true,
        ]);
        $this->endpoint = route('admin.security-activity.notifications');
        Http::preventStrayRequests();
        Mail::fake();
    }

    private function incident(): void
    {
        for ($i = 0; $i < 3; $i++) {
            AccountSecurityActivity::record('login', 'google', 'provider_error');
        }
    }

    private function requestCode(): string
    {
        $this->actingAs($this->owner)->post($this->endpoint, ['action' => 'request'])
            ->assertRedirect()->assertSessionHas('security_delivery_result.ok', true);
        $message = Http::recorded()->last()[0]->data();
        $this->assertSame('262639000000', $message['recipient']);
        preg_match('/\b[0-9]{6}\b/', $message['content'], $match);
        $this->assertNotEmpty($match);
        return $match[0];
    }

    private function activate(string $mode): void
    {
        $code = $this->requestCode();
        $this->post($this->endpoint, ['action' => 'verify', 'code' => $code, 'mode' => $mode])
            ->assertSessionHas('security_delivery_result.ok', true);
        $this->assertTrue(SecurityAlertContacts::panel($this->owner)['verified']);
        auth()->logout();
    }

    public function test_crawling_does_not_spend_sms_credits_or_delay_login_notifications_with_sms_enabled(): void
    {
        Http::fake(['api.brevo.com/*' => Http::response([], 201)]);
        $this->activate('both');
        DB::table('account_security_events')->insert([
            'agent_key' => 'other', 'action' => 'exploration', 'method' => 'tools',
            'outcome' => 'visit', 'hit_count' => 23, 'occurred_at' => now('UTC'),
        ]);
        SecurityAlertDelivery::run();
        Mail::assertSent(SecurityAlertMail::class, fn ($mail) => $mail->kinds === [RobotSurge::KIND]);
        Http::assertSentCount(1); // Only the opt-in code.
        $this->assertSame(0, SecurityAlertDelivery::smsUsed($this->owner->id));

        $this->incident();
        SecurityAlertDelivery::run();
        Http::assertSentCount(2);
        $this->assertSame(1, SecurityAlertDelivery::smsUsed($this->owner->id));
        Mail::assertSent(SecurityAlertMail::class, fn ($mail) => $mail->kinds === ['google']);
    }

    public function test_offline_simulation_uses_two_scheduler_ticks_and_never_masks_a_real_account_alert(): void
    {
        Http::fake(['api.brevo.com/*' => Http::response([], 201)]);
        $this->activate('both');
        $this->assertGuest();
        config(['session.driver' => 'database']);
        $member = User::factory()->create();
        $this->artisan('security:simulate-login-alert')->assertFailed();
        $this->artisan('security:simulate-login-alert --confirm')->assertSuccessful();
        $this->artisan('security:simulate-login-alert --confirm')->assertFailed();
        $this->travel(1)->minute();
        $this->artisan('security:deliver-alerts')->assertSuccessful();
        Mail::assertNothingSent();
        Http::assertSentCount(1); // Only the opt-in code.
        $this->assertDatabaseCount('security_alert_deliveries', 0);

        $this->travel(1)->minute();
        $this->artisan('security:deliver-alerts')->assertSuccessful();
        $this->travel(1)->minute();
        $this->artisan('security:deliver-alerts')->assertSuccessful();
        $this->assertSame([], SecurityAlerts::recent(now('UTC')));
        $this->assertDatabaseCount('account_security_events', 0);
        $this->assertDatabaseCount('security_alert_deliveries', 1);
        $this->assertSame(1, SecurityAlertDelivery::smsUsed($this->owner->id));
        Mail::assertSentCount(1);
        Mail::assertSent(SecurityAlertMail::class, function ($mail) {
            $mail->assertSeeInText('TEST AUTOMATIQUE')->assertSeeInText('cinq refus')
                ->assertDontSeeInText('une activité à vérifier');

            return $mail->kinds === [SecurityAlertSimulation::KIND] && $mail->hasTo($this->owner->email);
        });
        Http::assertSentCount(2);
        $body = Http::recorded()->last()[0]->data();
        $this->assertSame('262639000000', $body['recipient']);
        $this->assertStringContainsString('TEST AUTOMATIQUE', $body['content']);
        $this->assertLessThanOrEqual(160, strlen($body['content']));

        // A genuine event stream in the isolated test database has its own cooldown.
        foreach (range(1, 5) as $count) {
            AccountSecurityActivity::record('login', 'password', 'invalid', $member->id, $member->email);
            $this->artisan('security:deliver-alerts')->assertSuccessful();
            Mail::assertSentCount($count < 5 ? 1 : 2);
            Http::assertSentCount($count < 5 ? 2 : 3);
        }
        Mail::assertSent(SecurityAlertMail::class, fn ($mail) => $mail->kinds === ['account']);
        $this->assertStringNotContainsString('TEST', Http::recorded()->last()[0]->data()['content']);
        $this->assertGuest();
    }

    public function test_no_simulation_if_email_only_online_reconnected_or_expired(): void
    {
        Http::fake(['api.brevo.com/*' => Http::response([], 201)]);
        $command = 'security:simulate-login-alert --confirm';
        $this->artisan($command)->assertFailed();
        $this->activate('both');
        config(['session.driver' => 'database']);
        $this->artisan($command)->assertSuccessful();
        SecurityAlertDelivery::run();
        DB::table('sessions')->insert(['id' => 'owner-test', 'user_id' => $this->owner->id,
            'last_activity' => now()->timestamp, 'payload' => '']);
        $this->travel(1)->minute();
        SecurityAlertDelivery::run();
        DB::table('sessions')->where('id', 'owner-test')->delete();
        SecurityAlertDelivery::run();
        $this->travel(31)->minutes();
        $this->artisan($command)->assertSuccessful();
        $this->travel(6)->minutes();
        SecurityAlertDelivery::run();
        SecurityAlertDelivery::run();
        Mail::assertNothingSent();
        Http::assertSentCount(1);
        $this->assertDatabaseCount('security_alert_deliveries', 0);
    }

    public function test_schedule_works_without_a_browser_batches_alerts_and_avoids_replays(): void
    {
        $this->assertGuest();
        $this->artisan('security:deliver-alerts')->assertSuccessful();
        AccountSecurityActivity::visit('google_return', 'amazon_search');
        for ($i = 0; $i < 5; $i++) {
            AccountSecurityActivity::record('login', 'google', 'cancelled');
        }
        AccountSecurityActivity::record('login', 'google', 'failed');
        $this->travel(2)->minutes();
        SecurityAlertDelivery::run();
        Mail::assertNothingSent();
        $this->travel(2)->minutes();
        AccountSecurityActivity::record('login', 'google', 'failed');
        AccountSecurityActivity::record('login', 'google', 'failed');
        $member = User::factory()->create();
        for ($i = 0; $i < 5; $i++) {
            AccountSecurityActivity::record('login', 'password', 'invalid', $member->id, $member->email);
        }
        $this->artisan('security:deliver-alerts')->assertSuccessful();
        SecurityAlertDelivery::run();
        Mail::assertSent(SecurityAlertMail::class, function ($mail) use ($member) {
            $mail->assertSeeInText('Erreurs techniques Google')->assertSeeInText('Refus répétés sur un compte')
                ->assertSeeInText(route('admin.security-activity'))->assertDontSeeInText($member->email)
                ->assertDontSeeInText($member->name)->assertDontSeeInText($this->owner->phone);
            return $mail->hasTo($this->owner->email) && count($mail->to) === 1;
        });
        $this->travel(12)->minutes();
        $this->incident();
        SecurityAlertDelivery::run();
        Mail::assertSentCount(1);
        $this->travel(19)->minutes();
        SecurityAlertDelivery::run();
        Mail::assertSentCount(1);
        $this->incident();
        SecurityAlertDelivery::run();
        Mail::assertSentCount(2);
        $this->assertDatabaseCount('security_alert_deliveries', 2);
        $this->assertDatabaseHas('security_alert_deliveries', ['mail_status' => 'sent', 'sms_status' => 'off']);
        Http::assertNothingSent();
    }

    public function test_only_verified_active_principal_controls_recipients_and_can_send_a_limited_test(): void
    {
        $this->postJson($this->endpoint, ['action' => 'test'])->assertUnauthorized();
        $delegate = User::factory()->delegatedAdmin('view_security_activity')->create();
        $this->actingAs($delegate)->get(route('admin.security-activity'))->assertOk()->assertDontSee('Alertes hors connexion');
        $this->post($this->endpoint, ['action' => 'test'])->assertForbidden();
        $this->actingAs($this->owner)->get(route('admin.security-activity'))->assertOk()->assertSee('Alertes hors connexion')
            ->assertSee('Recevoir un code par SMS')->assertDontSee($this->owner->phone);
        $this->post($this->endpoint, ['action' => 'test', 'email' => $delegate->email])->assertStatus(422);
        $this->post($this->endpoint, ['action' => 'save', 'mode' => 'sms'])->assertSessionHas('security_delivery_result.ok', false);
        $this->post($this->endpoint, ['action' => 'test'])->assertSessionHas('security_delivery_result.ok', true);
        $this->post($this->endpoint, ['action' => 'test'])->assertSessionHas('security_delivery_result.ok', false);
        Mail::assertSent(SecurityAlertMail::class, fn ($mail) => $mail->hasTo($this->owner->email) && $mail->kinds === []);
        $this->owner->forceFill(['email_verified_at' => null])->save();
        $this->post($this->endpoint, ['action' => 'test'])->assertForbidden();
        $this->incident();
        SecurityAlertDelivery::run();
        $this->owner->forceFill(['email_verified_at' => now(), 'is_active' => false])->save();
        SecurityAlertDelivery::run();
        Mail::assertSentCount(1);
        Http::assertNothingSent();
    }

    public function test_sms_and_email_require_confirmation_and_a_changed_number_gets_no_alert(): void
    {
        Http::fake(['api.brevo.com/*' => Http::response(['messageId' => 42], 201)]);
        $this->activate('both');
        $this->assertGuest();
        $this->incident();
        SecurityAlertDelivery::run();
        SecurityAlertDelivery::run();
        Mail::assertSentCount(1);
        Http::assertSentCount(2);
        $body = Http::recorded()->last()[0]->data();
        $this->assertSame('262639000000', $body['recipient']);
        $this->assertStringContainsString('Securite', $body['content']);
        $this->assertLessThanOrEqual(160, strlen($body['content']));
        $this->assertStringNotContainsString('@', $body['content']);
        $this->owner->update(['phone' => '0639000011']);
        $this->travel(31)->minutes();
        $this->incident();
        SecurityAlertDelivery::run();
        Http::assertSentCount(2);
        Mail::assertSentCount(2);
        $this->assertFalse(SecurityAlertContacts::panel($this->owner)['verified']);
    }

    public function test_bad_expired_replayed_and_misdirected_codes_cannot_activate_sms(): void
    {
        Http::fake(['api.brevo.com/*' => Http::response([], 201)]);
        $correct = $this->requestCode();
        $this->post($this->endpoint, ['action' => 'request'])->assertSessionHas('security_delivery_result.ok', false);
        $payload = ['action' => 'verify', 'mode' => 'sms'];
        for ($i = 0; $i < 5; $i++) {
            $this->post($this->endpoint, $payload + ['code' => $correct === '000000' ? '111111' : '000000'])
                ->assertSessionHas('security_delivery_result.ok', false);
        }
        $this->post($this->endpoint, $payload + ['code' => $correct])->assertSessionHas('security_delivery_result.ok', false);
        $this->travel(2)->minutes();
        $next = $this->requestCode();
        $this->travel(11)->minutes();
        $this->post($this->endpoint, $payload + ['code' => $next])->assertSessionHas('security_delivery_result.ok', false);
        $final = $this->requestCode();
        $this->owner->update(['phone' => '0639000022']);
        $this->post($this->endpoint, $payload + ['code' => $final])->assertSessionHas('security_delivery_result.ok', false);
        $this->travel(2)->minutes();
        $this->post($this->endpoint, ['action' => 'request'])->assertSessionHas('security_delivery_result.ok', false);
        Http::assertSentCount(3);
        $this->assertFalse(SecurityAlertContacts::panel($this->owner)['verified']);
    }

    public function test_unavailable_or_rejected_sms_uses_email_once_and_never_resends_the_paid_message(): void
    {
        Http::fake(['api.brevo.com/*' => Http::sequence()->push([], 201)->push(['error' => 'unavailable'], 503)]);
        $this->activate('sms');
        $this->incident();
        SecurityAlertDelivery::run();
        SecurityAlertDelivery::run();
        $this->assertDatabaseHas('security_alert_deliveries', ['sms_status' => 'failed', 'mail_status' => 'sent']);
        Mail::assertSentCount(1);
        $this->travel(31)->minutes();
        config(['services.sms.driver' => null]);
        $this->incident();
        SecurityAlertDelivery::run();
        Mail::assertSentCount(2);
        Http::assertSentCount(2);
    }

    public function test_daily_sms_budget_and_switch_back_to_email(): void
    {
        Http::fake(['api.brevo.com/*' => Http::response([], 201)]);
        $this->activate('sms');
        for ($i = 0; $i < 3; $i++) {
            $this->incident();
            SecurityAlertDelivery::run();
            $this->travel(31)->minutes();
        }
        Mail::assertNothingSent();
        $this->incident();
        SecurityAlertDelivery::run();
        $this->assertDatabaseHas('security_alert_deliveries', ['sms_status' => 'reserved', 'mail_status' => 'sent']);
        Mail::assertSentCount(1);
        Http::assertSentCount(4);
        $this->assertSame(3, SecurityAlertDelivery::smsUsed($this->owner->id));
        $this->actingAs($this->owner)->post($this->endpoint, ['action' => 'save', 'mode' => 'mail'])
            ->assertSessionHas('security_delivery_result.ok', true);
        $this->assertFalse(SecurityAlertContacts::panel($this->owner)['verified']);
        $this->travel(25)->hours();
        $this->incident();
        SecurityAlertDelivery::run();
        Mail::assertSentCount(2);
        Http::assertSentCount(4);
    }

    public function test_a_scheduled_restart_recovers_an_interrupted_sms_with_email_only(): void
    {
        Http::fake(['api.brevo.com/*' => Http::response([], 201)]);
        $this->activate('sms');
        DB::table('security_alert_deliveries')->insert([
            'user_id' => $this->owner->id, 'kinds' => '["google"]', 'occurred_at' => now(),
            'sms_status' => 'sending', 'mail_status' => 'standby', 'due_at' => now(), 'created_at' => now(),
        ]);
        $lock = Cache::store('database')->lock('security-alerts:dispatch', 240);
        $this->assertTrue($lock->get());
        SecurityAlertDelivery::run();
        Mail::assertNothingSent();
        $lock->release();
        SecurityAlertDelivery::run();
        Mail::assertSentCount(1);
        Http::assertSentCount(1);
        $this->assertDatabaseHas('security_alert_deliveries', ['sms_status' => 'uncertain', 'mail_status' => 'sent']);
    }

    public function test_email_retries_are_bounded_and_do_not_repeat_a_successful_sms(): void
    {
        Http::fake(['api.brevo.com/*' => Http::response([], 201)]);
        $this->activate('both');
        $transport = \Mockery::mock();
        $transport->shouldReceive('to')->with($this->owner->email)->times(3)->andReturnSelf();
        $transport->shouldReceive('send')->times(3)->andThrow(new \RuntimeException('simulated outage'));
        Mail::swap($transport);
        $this->incident();
        SecurityAlertDelivery::run();
        SecurityAlertDelivery::run();
        $this->assertDatabaseHas('security_alert_deliveries', ['mail_status' => 'pending', 'mail_attempts' => 1]);
        $this->travel(2)->minutes();
        SecurityAlertDelivery::run();
        $this->assertDatabaseHas('security_alert_deliveries', ['mail_status' => 'pending', 'mail_attempts' => 2]);
        $this->travel(10)->minutes();
        SecurityAlertDelivery::run();
        $this->assertDatabaseHas('security_alert_deliveries', [
            'mail_status' => 'failed', 'sms_status' => 'sent', 'mail_attempts' => 3, 'due_at' => null,
        ]);
        Http::assertSentCount(2);
        $this->travel(49)->hours();
        SecurityAlertDelivery::run();
        $this->assertDatabaseCount('security_alert_deliveries', 0);
    }
}
