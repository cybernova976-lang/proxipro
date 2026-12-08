<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class PasswordResetFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_password_reset_request_uses_french_status_message(): void
    {
        Notification::fake();
        config(['app.url' => 'https://www.prokejem.fr']);

        $user = User::factory()->create();

        $response = $this
            ->withHeader('Host', 'web-production-daad.up.railway.app')
            ->post('/password/email', [
                'email' => $user->email,
            ]);

        $response
            ->assertRedirect()
            ->assertSessionHas('status', __('passwords.sent'));

        Notification::assertSentTo($user, ResetPassword::class);

        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user) {
            $mailMessage = $notification->toMail($user);

            $this->assertSame('Réinitialisation de votre mot de passe Prokejem', $mailMessage->subject);
            $this->assertSame('emails.auth.reset-password', $mailMessage->view);
            $this->assertSame($user->name, $mailMessage->viewData['userName']);
            $this->assertSame(config('app.name', 'Prokejem'), $mailMessage->viewData['appName']);
            $this->assertNotEmpty($mailMessage->viewData['supportEmail']);
            $this->assertStringStartsWith(
                'https://www.prokejem.fr/password/reset/',
                $mailMessage->viewData['resetUrl']
            );

            return true;
        });
    }

    public function test_user_can_open_reset_link_and_submit_new_password(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('old-password-123'),
        ]);

        $token = Password::broker()->createToken($user);

        $resetUrl = route('password.reset', [
            'token' => $token,
            'email' => $user->email,
        ]);

        $this->get($resetUrl)
            ->assertOk()
            ->assertSee('Définissez un nouveau mot de passe')
            ->assertSee($user->email);

        $response = $this->post(route('password.update'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'nouveau-mot-de-passe-456',
            'password_confirmation' => 'nouveau-mot-de-passe-456',
        ]);

        $response->assertRedirect('/feed');
        $this->assertAuthenticatedAs($user);
        $this->assertTrue(Hash::check('nouveau-mot-de-passe-456', $user->fresh()->password));
    }
    public function test_missing_or_different_confirmation_has_its_own_error(): void
    {
        $user = User::factory()->create();
        $token = Password::broker()->createToken($user);
        foreach (['', 'different-password'] as $confirmation) {
            $this->post(route('password.update'), [
                'token' => $token, 'email' => $user->email,
                'password' => 'new-password-123', 'password_confirmation' => $confirmation,
            ])->assertSessionHasErrors('password_confirmation');
        }
        $this->assertGuest();
        $this->assertTrue(Password::broker()->tokenExists($user, $token));
    }

    public function test_email_limit_returns_to_form_with_wait_message(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        for ($i = 0; $i < 4; $i++) {
            $response = $this->post(route('password.email'), ['email' => $user->email]);
        }
        $response->assertRedirect(route('password.request'))
            ->assertSessionHasErrors('email')
            ->assertHeader('Retry-After');
        $this->get(route('password.request'))->assertOk()->assertSee('Trop de tentatives.');
        Notification::assertSentToTimes($user, ResetPassword::class, 1);
        $this->assertSame(3, \Illuminate\Support\Facades\DB::table('account_security_events')
            ->where(['user_id' => $user->id, 'action' => 'reset_request', 'method' => 'email', 'outcome' => 'limited'])->count());
    }

    public function test_other_auth_attempts_do_not_consume_password_reset_limit(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/password/reset', []);
        }
        Notification::fake();
        $user = User::factory()->create();
        $this->post(route('password.email'), ['email' => $user->email])
            ->assertSessionHas('status', __('passwords.sent'));
    }
}
