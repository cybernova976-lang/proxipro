<?php

namespace Tests\Feature\Pro;

use App\Mail\EmailVerificationCode;
use App\Mail\InvoiceDecisionMail;
use App\Mail\PublisherInvitation;
use App\Models\User;
use App\Services\EInvoicing\ApprovalRequired;
use App\Services\EInvoicing\InvoiceAlerts;
use App\Services\EInvoicing\InvoiceContacts;
use App\Services\EInvoicing\OperationApproval;
use App\Services\SmsSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use Tests\TestCase;

final class InvoiceAlertsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->owner = User::factory()->completeForVerification()->create(['account_type' => 'professionnel', 'is_active' => true,
            'siret' => '99999999800011', 'company_name' => 'Atelier Test', 'identity_verified' => true,
            'country' => 'France', 'phone' => '0600000001']);
        config(['admin.principal_admin.email' => 'principal@example.test']);
        $this->admin = User::factory()->principalAdmin()->create(['is_active' => true]);
        config(['einvoicing.controlled' => true, 'einvoicing.partner' => ['client_id' => 'test',
            'secret' => 'dummy', 'pilot_ids' => [(string) $this->owner->id]], 'mail.default' => 'array',
            'services.sms.driver' => 'brevo', 'services.sms.brevo_key' => 'dummy']);
    }

    private function ticket(string $action = 'send'): object
    {
        try {
            OperationApproval::execute($this->owner, null, [$action,
                ['Référence' => 'F-10', 'Montant' => '250 EUR', 'Destinataire' => 'confidentiel']], fn () => $this->fail());
            $this->fail();
        } catch (ApprovalRequired) {
            return DB::table('einvoice_approvals')->latest('id')->first();
        }
    }

    private function decide(object $row, string $choice): void
    {
        OperationApproval::decide($this->admin, $row->id, ['decision' => $choice,
            'fingerprint' => $row->fingerprint, 'siren' => $row->siren, 'confirm' => true]);
        InvoiceAlerts::drain();
    }

    public function test_one_alert_per_channel_reminders_and_single_use_decision(): void
    {
        Mail::fake();
        $this->freezeTime();
        $row = $this->ticket();
        $this->assertSame($row->id, $this->ticket()->id);
        $this->assertSame(1, $this->admin->notifications()->count());
        InvoiceAlerts::drain();
        InvoiceAlerts::drain();
        Mail::assertSent(InvoiceDecisionMail::class, 1);
        Mail::assertSent(InvoiceDecisionMail::class, fn ($mail) => $mail->hasTo($this->admin->email)
            && $mail->details['Entreprise'] === 'Atelier Test' && str_contains($mail->signal['action_url'], 'ticket='.$row->id)
            && ! isset($mail->details['Destinataire']) && str_contains($mail->details['Coût estimé pour Prokejem'], '0,01'));
        $this->travel(2)->hours();
        $this->artisan('einvoices:deliver-alerts')->assertSuccessful();
        Mail::assertSent(InvoiceDecisionMail::class, 2);
        $this->decide($row, 'approved');
        $this->assertSame(1, $this->owner->notifications()->count());
        Mail::assertSent(InvoiceDecisionMail::class, fn ($mail) => $mail->hasTo($this->owner->email)
            && str_contains($mail->signal['title'], 'Accord obtenu') && ! $mail->details);
        $this->actingAs($this->owner)->get(route('pro.einvoices.partner.index'))->assertOk()
            ->assertSee('Mes alertes de validation')->assertSee('validation-'.$row->id);
        $this->decide($row, 'withdrawn');
        $this->travel(14)->hours();
        InvoiceAlerts::drain();
        Mail::assertSent(InvoiceDecisionMail::class, 4);
        $this->assertDatabaseHas('einvoice_alerts', ['event' => 'remind720', 'status' => 'cancelled']);
        $this->assertDatabaseHas('einvoice_alerts', ['event' => 'resume', 'status' => 'cancelled']);
    }

    public function test_prompt_use_does_not_silence_the_email_or_instruct_the_provider_to_repeat_the_action(): void
    {
        Mail::fake();
        $row = $this->ticket();
        OperationApproval::decide($this->admin, $row->id, ['decision' => 'approved',
            'fingerprint' => $row->fingerprint, 'siren' => $row->siren, 'confirm' => true]);
        OperationApproval::execute($this->owner, null, ['send',
            ['Référence' => 'F-10', 'Montant' => '250 EUR', 'Destinataire' => 'confidentiel']], fn () => true);
        InvoiceAlerts::drain();
        Mail::assertSent(InvoiceDecisionMail::class, 1);
        Mail::assertSent(InvoiceDecisionMail::class, fn ($mail) => $mail->hasTo($this->owner->email)
            && str_contains($mail->signal['message'], 'déjà utilisé'));
    }

    public function test_urgent_reminder_replaces_stale_ones_and_expiry_stops_them(): void
    {
        Mail::fake();
        $row = $this->ticket('report');
        $this->travel(13)->hours();
        InvoiceAlerts::drain();
        Mail::assertSent(InvoiceDecisionMail::class, 1);
        $this->assertDatabaseHas('einvoice_alerts', ['approval_id' => $row->id, 'kind' => 'report', 'event' => 'remind720',
            'channel' => 'mail', 'status' => 'sent']);
        $this->ticket('reply');
        $this->travel(25)->hours();
        InvoiceAlerts::drain();
        Mail::assertSent(InvoiceDecisionMail::class, 1);
        $this->assertSame(0, OperationApproval::pending());
    }

    public function test_preferences_and_spending_are_principal_only_and_enforced_at_delivery(): void
    {
        Mail::fake();
        $url = route('admin.einvoices.alerts');
        $settings = ['sms_limit' => 10, 'channels' => InvoiceAlerts::defaults()];
        $settings['channels']['send'] = ['bell'];
        $this->actingAs(User::factory()->delegatedAdmin('view_statistics')->create(['is_active' => true]));
        $this->get($url)->assertForbidden();
        $this->post($url, $settings)->assertForbidden();
        $this->actingAs($this->admin)->get($url)->assertOk()->assertSee('Alertes de facturation');
        $this->post($url, $settings)->assertSessionHasErrors('sms_limit');
        $this->assertSame(0, (int) InvoiceContacts::settings()->sms_limit);
        $this->post($url, $settings + ['authorize_sms' => 1])->assertSessionHas('success');
        $this->assertSame(10, (int) InvoiceContacts::settings()->sms_limit);
        $ticket = $this->ticket();
        InvoiceAlerts::drain();
        Mail::assertNothingSent();
        $this->decide($ticket, 'denied');
        Mail::assertSent(InvoiceDecisionMail::class, fn ($mail) => $mail->hasTo($this->owner->email)
            && str_contains($mail->signal['title'], 'refusée'));
        $this->get($url)->assertOk()->assertSee('Décision au prestataire');
        $this->get(route('admin.einvoices.approvals', ['history' => 1, 'ticket' => $ticket->id]))->assertOk()->assertSee('F-10');
    }

    public function test_push_for_the_admin_and_provider_respects_subscription_and_opt_out(): void
    {
        Mail::fake();
        Notification::fake();
        config(['webpush.vapid.public_key' => 'test', 'webpush.vapid.private_key' => 'test']);
        foreach ([$this->admin, $this->owner] as $user) {
            $user->updatePushSubscription('https://push.example.test/'.$user->id, 'key', 'token');
        }
        $row = $this->ticket();
        InvoiceAlerts::drain();
        $this->travel(31)->minutes();
        InvoiceAlerts::drain();
        $this->assertSame(2, DB::table('einvoice_alerts')->where('channel', 'push')->where('status', 'sent')->count());
        $this->decide($row, 'approved');
        Notification::assertSentTo($this->owner, \App\Notifications\EInvoicePilotAlert::class,
            fn ($notice, $channels) => in_array(WebPushChannel::class, $channels, true));
        $this->actingAs($this->owner)->post(route('pro.einvoices.partner.alerts'), ['action' => 'push'])->assertSessionHas('success');
        $this->travel(31)->minutes();
        InvoiceAlerts::drain();
        $this->assertDatabaseHas('einvoice_alerts', ['event' => 'resume', 'channel' => 'push', 'status' => 'disabled']);
    }

    public function test_verified_sms_and_fallback_for_exhausted_budget_or_changed_phone(): void
    {
        Mail::fake();
        $sms = $this->mock(SmsSender::class);
        $url = route('pro.einvoices.partner.alerts');
        $this->actingAs($this->owner)->post($url, ['action' => 'request'])->assertSessionHas('error');
        DB::table('einvoice_alert_settings')->update(['sms_limit' => 2]);
        $code = null;
        $sms->shouldReceive('send')->twice()->andReturnUsing(function ($to, $body) use (&$code) {
            $this->assertSame('33600000001', $to);
            if (preg_match('/Code (\d{6})/', $body, $parts)) {
                $code = $parts[1];
            } else {
                $this->assertStringContainsString('refusee', $body);
            }
        });
        $this->post($url, ['action' => 'request'])->assertSessionHas('success');
        $this->assertNotNull($code);
        $this->post($url, ['action' => 'verify', 'code' => '000000'])->assertSessionHas('error');
        $this->post($url, ['action' => 'verify', 'code' => $code])->assertSessionHas('success');
        $this->assertTrue(InvoiceContacts::preferences($this->owner)['sms']);
        $this->decide($this->ticket(), 'denied');
        $this->assertDatabaseHas('einvoice_alerts', ['channel' => 'sms', 'status' => 'sent']);
        $this->decide($this->ticket(), 'approved');
        InvoiceAlerts::drain();
        $this->assertDatabaseHas('einvoice_alerts', ['channel' => 'sms', 'status' => 'fallback']);
        Mail::assertSent(InvoiceDecisionMail::class, 1);
        $this->owner->update(['phone' => '0600000002']);
        $this->assertFalse(InvoiceContacts::preferences($this->owner)['sms']);
    }

    public function test_failed_sms_uses_one_email_and_does_not_repeat_a_charge(): void
    {
        Mail::fake();
        $sms = $this->mock(SmsSender::class);
        $code = null;
        $sms->shouldReceive('send')->once()->andReturnUsing(function ($to, $body) use (&$code) {
            preg_match('/Code (\d{6})/', $body, $parts);
            $code = $parts[1];
        });
        $sms->shouldReceive('send')->once()->andThrow(new \RuntimeException('timeout'));
        DB::table('einvoice_alert_settings')->update(['sms_limit' => 3]);
        InvoiceContacts::update($this->owner, ['action' => 'request']);
        InvoiceContacts::update($this->owner, ['action' => 'verify', 'code' => $code]);
        $this->decide($this->ticket(), 'approved');
        InvoiceAlerts::drain();
        InvoiceAlerts::drain();
        Mail::assertSent(InvoiceDecisionMail::class, 1);
        $this->assertSame(2, (int) InvoiceContacts::settings()->sms_used);
        $this->assertDatabaseHas('einvoice_alerts', ['channel' => 'sms', 'attempts' => 1, 'status' => 'failed']);
    }

    public function test_repeated_failures_raise_one_unusual_activity_alert_without_replaying_work(): void
    {
        Mail::fake();
        foreach (range(1, 4) as $i) {
            $r = $this->ticket();
            $this->decide($r, 'approved');
            try {
                OperationApproval::execute($this->owner, null, ['send',
                    ['Référence' => 'F-10', 'Montant' => '250 EUR', 'Destinataire' => 'confidentiel']],
                    fn () => throw new \RuntimeException('simulated'));
                $this->fail();
            } catch (\RuntimeException $exception) {
                $this->assertSame('simulated', $exception->getMessage());
            }
        }
        InvoiceAlerts::drain();
        $this->assertSame(1, DB::table('einvoice_alerts')->where('event', 'unusual')->where('channel', 'mail')->count());
        $this->assertSame(4, DB::table('einvoice_approvals')->where('state', 'failed')->count());
    }

    public function test_mail_transport_preserves_activation_links_and_text_alternatives(): void
    {
        $invitation = Mail::to('test@outlook.fr')->send(new PublisherInvitation('123456', 'Atelier Démo'));
        $email = $invitation->getOriginalMessage();
        $this->assertNull($email->getHtmlBody());
        $this->assertStringContainsString(route('auth.publisher.show'), $email->getTextBody());
        $this->assertStringContainsString('Atelier Démo', $email->getTextBody());
        $this->assertStringContainsString('123456', $email->getTextBody());
        $other = Mail::to('test@example.test')->send(new EmailVerificationCode('987654', 'Démo'))->getOriginalMessage();
        $this->assertNotNull($other->getHtmlBody());
        $this->assertStringContainsString('987654', $other->getTextBody());
        $alert = Mail::to('test@example.test')->send(new InvoiceDecisionMail(['title' => 'Décision reçue',
            'message' => 'Vous êtes informé.', 'action_url' => 'https://example.test/validation?a=1&b=2']))->getOriginalMessage();
        $this->assertNull($alert->getHtmlBody());
        $this->assertStringContainsString('?a=1&b=2', $alert->getTextBody());
    }
}
