<?php

namespace Tests\Feature\Auth;

use App\Http\Controllers\Auth\PasswordSmsController;
use App\Models\User;
use App\Services\PasswordResetSms;
use App\Services\SmsSender;
use ArrayObject;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Mot de passe oublié : le membre choisit de recevoir un lien par e-mail ou un
 * code par SMS. Un nouveau code n'est possible qu'une minute après le précédent.
 */
class PasswordResetSmsTest extends TestCase
{
    use RefreshDatabase;

    private ArrayObject $sent;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.sms.driver' => 'log']);
        $this->sent = new ArrayObject;
        $this->app->instance(SmsSender::class, new class($this->sent) extends SmsSender
        {
            public function __construct(private ArrayObject $sent) {}

            public function send(string $recipient, string $text): void
            {
                $this->sent->append(['to' => $recipient, 'text' => $text]);
            }
        });
    }

    private function member(array $attributes = []): User
    {
        return User::factory()->create($attributes + [
            'email' => 'membre.sms@example.test', 'phone' => '06 39 12 34 56', 'country' => 'Mayotte',
        ]);
    }

    private function lastCode(): string
    {
        $this->assertNotEmpty($this->sent);
        preg_match('/\b(\d{6})\b/', $this->sent[count($this->sent) - 1]['text'], $match);

        return $match[1];
    }

    private function requestSms(string $email = 'membre.sms@example.test')
    {
        return $this->from(route('password.request'))->post(route('password.email'), ['email' => $email, 'channel' => 'sms']);
    }

    public function test_the_sms_choice_appears_only_when_a_sending_service_is_configured(): void
    {
        config(['services.sms.driver' => null]);
        $this->get(route('password.request'))->assertOk()
            ->assertSee('Recevez un lien sécurisé')
            ->assertDontSee('name="channel"', false);

        config(['services.sms.driver' => 'log']);
        $this->get(route('password.request'))->assertOk()
            ->assertSee("Recevez un lien par e-mail ou un code par\u{00A0}SMS.")
            ->assertSee('value="sms"', false)
            ->assertSee('Par SMS')
            ->assertSee('un code à 6 chiffres');

        // Le service « log » n'envoie rien : il n'est jamais accepté en production.
        $this->app['env'] = 'production';
        $this->assertFalse(SmsSender::enabled());
        config(['services.sms.driver' => 'brevo', 'services.sms.brevo_key' => 'cle-de-test']);
        $this->assertTrue(SmsSender::enabled());
        $this->app['env'] = 'testing';
    }

    public function test_a_member_receives_a_code_by_sms_then_chooses_a_new_password(): void
    {
        $this->freezeTime();
        $member = $this->member();

        $this->requestSms()->assertRedirect(route('password.sms.show'))
            ->assertSessionHas(PasswordSmsController::SESSION_KEY, $member->id);
        $this->assertCount(1, $this->sent);
        $this->assertSame('262639123456', $this->sent[0]['to']);
        $this->assertStringStartsWith('Prokejem : votre code', $this->sent[0]['text']);
        $this->assertLessThanOrEqual(160, mb_strlen($this->sent[0]['text']));
        $code = $this->lastCode();

        $this->get(route('password.sms.show'))->assertOk()
            ->assertSee('Saisissez le code reçu')
            ->assertSee('se terminant par&nbsp;56', false)
            ->assertSee('autocomplete="one-time-code"', false)
            ->assertSee('data-seconds="60" disabled', false)
            ->assertSee('dans <span data-resend-timer>1:00</span>', false);

        $wrong = $code === '000000' ? '111111' : '000000';
        $this->from(route('password.sms.show'))->post(route('password.sms.verify'), ['code' => $wrong])
            ->assertRedirect(route('password.sms.show'))
            ->assertSessionHasErrors(['code' => 'Code incorrect. Il vous reste 4 essais.']);

        $response = $this->post(route('password.sms.verify'), ['code' => $code])
            ->assertSessionMissing(PasswordSmsController::SESSION_KEY);
        $location = $response->headers->get('Location');
        $this->assertStringStartsWith(url('/password/reset/'), $location);
        $this->assertStringContainsString('email=membre.sms%40example.test', $location);

        $token = basename(parse_url($location, PHP_URL_PATH));
        $this->get($location)->assertOk()->assertSee('Définissez un nouveau mot de passe');
        $this->post(route('password.update'), [
            'token' => $token, 'email' => $member->email,
            'password' => 'nouveau-mot-de-passe-2026', 'password_confirmation' => 'nouveau-mot-de-passe-2026',
        ])->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('nouveau-mot-de-passe-2026', $member->fresh()->password));
        foreach ([['reset_request', 'sent'], ['sms_check', 'invalid'], ['sms_check', 'success'], ['reset', 'success']] as [$action, $outcome]) {
            $this->assertDatabaseHas('account_security_events', ['action' => $action, 'method' => 'sms', 'outcome' => $outcome, 'user_id' => $member->id]);
        }

        // Le code ne sert qu'une fois.
        $this->post(route('password.sms.verify'), ['code' => $code])->assertRedirect(route('password.request'));
    }

    public function test_a_new_code_can_only_be_asked_one_minute_later_and_the_page_counts_down(): void
    {
        $this->freezeTime();
        $this->member();
        $this->requestSms();
        $first = $this->lastCode();

        $this->from(route('password.sms.show'))->post(route('password.sms.resend'))
            ->assertSessionHasErrors(['code' => 'Patientez encore 60 secondes avant de demander un nouveau code.']);
        $this->assertCount(1, $this->sent);

        $this->travel(30)->seconds();
        $this->get(route('password.sms.show'))->assertOk()
            ->assertSee('data-seconds="30" disabled', false)
            ->assertSee('dans <span data-resend-timer>0:30</span>', false);

        $this->travel(31)->seconds();
        $this->get(route('password.sms.show'))->assertOk()
            ->assertSee('data-seconds="0" ', false)
            ->assertDontSee('data-seconds="0" disabled', false);
        $this->from(route('password.sms.show'))->post(route('password.sms.resend'))
            ->assertSessionHas('status', 'Un nouveau code vient de vous être envoyé.');
        $this->assertCount(2, $this->sent);

        // Seul le dernier code est valable.
        $second = $this->lastCode();
        if ($first !== $second) {
            $this->from(route('password.sms.show'))->post(route('password.sms.verify'), ['code' => $first])
                ->assertSessionHasErrors('code');
        }
        $this->post(route('password.sms.verify'), ['code' => $second])->assertRedirectContains('/password/reset/');
    }

    public function test_a_code_is_blocked_after_five_wrong_attempts_and_expires_after_ten_minutes(): void
    {
        $this->freezeTime();
        $member = $this->member();
        $this->requestSms();
        $code = $this->lastCode();
        $wrong = $code === '000000' ? '111111' : '000000';

        for ($i = 0; $i < 4; $i++) {
            $this->from(route('password.sms.show'))->post(route('password.sms.verify'), ['code' => $wrong]);
        }
        $this->travel(61)->seconds();
        $this->from(route('password.sms.show'))->post(route('password.sms.verify'), ['code' => $wrong])
            ->assertSessionHasErrors(['code' => 'Trop d’essais avec ce code. Demandez-en un nouveau.']);
        $this->from(route('password.sms.show'))->post(route('password.sms.verify'), ['code' => $code])
            ->assertSessionHasErrors(['code' => 'Trop d’essais avec ce code. Demandez-en un nouveau.']);

        $sms = app(PasswordResetSms::class);
        $this->assertSame('sent', $sms->send($member));
        $fresh = $this->lastCode();
        $this->travel(11)->minutes();
        $this->assertSame('expired', $sms->verify($member, $fresh));
    }

    public function test_no_sms_without_a_usable_number_and_at_most_five_a_day(): void
    {
        $this->member(['phone' => null]);
        $this->requestSms()->assertRedirect(route('password.request'))
            ->assertSessionHasErrors(['email' => 'Aucun numéro de mobile n’est enregistré sur ce compte. Recevez plutôt le lien par e-mail.']);
        $this->requestSms('inconnu@example.test')->assertSessionHasErrors(['email' => __('passwords.user')]);
        $this->assertCount(0, $this->sent);
        $this->get(route('password.sms.show'))->assertRedirect(route('password.request'));

        $this->freezeTime();
        $member = User::factory()->create(['phone' => '0612345678', 'country' => 'France']);
        $sms = app(PasswordResetSms::class);
        for ($i = 0; $i < PasswordResetSms::DAILY_LIMIT; $i++) {
            $this->assertSame('sent', $sms->send($member));
            $this->travel(61)->seconds();
        }
        $this->assertSame('limit', $sms->send($member));
        $this->assertCount(5, $this->sent);
        $this->assertSame('33612345678', $this->sent[0]['to']);
    }

    public function test_brevo_receives_the_sms_and_a_refusal_sends_nothing(): void
    {
        config(['services.sms.driver' => 'brevo', 'services.sms.brevo_key' => 'cle-de-test', 'services.sms.sender' => 'Prokejem']);
        Http::fake(['api.brevo.com/*' => Http::sequence()
            ->push(['messageId' => 1511882900100020], 201)
            ->push(['code' => 'not_enough_credits'], 402)]);

        (new SmsSender)->send('262639123456', 'Bonjour');

        Http::assertSent(fn ($request) => $request->url() === 'https://api.brevo.com/v3/transactionalSMS/send'
            && $request->hasHeader('api-key', 'cle-de-test')
            && $request['recipient'] === '262639123456'
            && $request['sender'] === 'Prokejem'
            && $request['type'] === 'transactional'
            && $request['content'] === 'Bonjour');

        // Crédits épuisés ou numéro refusé : aucun code n'est gardé, le membre est prévenu.
        $this->app->forgetInstance(SmsSender::class);
        $this->member();
        $this->requestSms()->assertSessionHasErrors(['email' => 'Le SMS n’a pas pu être envoyé. Réessayez dans quelques instants ou recevez le lien par e-mail.']);
        $this->assertSame(0, app(PasswordResetSms::class)->secondsBeforeResend(User::where('email', 'membre.sms@example.test')->sole()));
    }

    public function test_after_the_link_is_sent_the_form_is_no_longer_shown(): void
    {
        Notification::fake();
        $this->member();

        $this->from(route('password.request'))->post(route('password.email'), ['email' => 'membre.sms@example.test', 'channel' => 'email'])
            ->assertRedirect(route('password.request'));
        $this->get(route('password.request'))->assertOk()
            ->assertSee('Lien envoyé')
            ->assertSee('membre.sms@example.test')
            ->assertSee('Saisir une autre adresse')
            ->assertDontSee('name="email"', false)
            ->assertDontSee('Envoyer le lien')
            ->assertSee('Revenir à la page de connexion');

        // « Saisir une autre adresse » rouvre le formulaire vide.
        $this->get(route('password.request'))->assertOk()->assertSee('name="email"', false)->assertDontSee('Lien envoyé');
    }

    public function test_the_login_page_writes_forgotten_password_in_full_under_the_password(): void
    {
        $this->get(route('login'))->assertOk()
            ->assertSeeInOrder(['id="password"', 'data-forgot-password>Mot de passe oublié ?</a>', 'Se connecter'], false)
            ->assertDontSee('>Oublié ?<', false);
    }
}
