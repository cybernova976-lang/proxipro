<?php

namespace Tests\Feature\Auth;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * À l'inscription, le téléphone est facultatif pour tout le monde (particulier
 * compris) et enregistré avec l'indicatif du pays choisi.
 */
class RegistrationPhoneTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Setting::set('email_verification_enabled', '0');
    }

    private function register(array $overrides = [])
    {
        return $this->from(route('register'))->post(route('register'), $overrides + [
            'account_type' => 'particulier', 'firstname' => 'Amina', 'lastname' => 'Martin',
            'email' => 'amina.telephone@example.test', 'country' => 'Mayotte', 'city' => 'Mamoudzou',
            'password' => 'mot-de-passe-solide-2026', 'password_confirmation' => 'mot-de-passe-solide-2026',
            'terms' => '1', 'website_url' => '',
        ]);
    }

    public function test_the_form_shows_one_optional_phone_field_with_the_dial_code_of_the_country(): void
    {
        $this->get(route('register'))->assertOk()
            ->assertSee('Téléphone mobile')
            ->assertSee('(facultatif)')
            ->assertSee('id="phone-dial"', false)
            ->assertSee('value="France" selected', false)
            ->assertSee('>+33</span>', false)
            ->assertSee('data-dial-codes="{&quot;France&quot;:&quot;33&quot;,&quot;Mayotte&quot;:&quot;262&quot;', false);
        $this->assertSame(1, substr_count($this->get(route('register'))->getContent(), 'name="phone"'));
        $this->withSession(['_old_input' => ['country' => 'Mayotte']])->get(route('register'))->assertOk()
            ->assertSee('value="Mayotte" selected', false)
            ->assertSee('>+262</span>', false);
    }

    public function test_a_private_person_can_give_a_phone_stored_with_the_dial_code(): void
    {
        $this->register(['phone' => '06 39 12 34 56'])->assertSessionHasNoErrors();
        $this->assertSame('+262639123456', User::where('email', 'amina.telephone@example.test')->sole()->phone);
    }

    public function test_the_phone_stays_optional(): void
    {
        $this->register()->assertSessionHasNoErrors();
        $this->assertNull(User::where('email', 'amina.telephone@example.test')->sole()->phone);
    }

    public function test_the_dial_code_follows_the_chosen_country_and_a_typed_one_is_kept(): void
    {
        $this->register(['phone' => '0470 12 34 56', 'country' => 'Belgique', 'city' => 'Bruxelles'])->assertSessionHasNoErrors();
        $this->assertSame('+32470123456', User::where('email', 'amina.telephone@example.test')->sole()->phone);
        $this->post(route('logout'));

        $this->register(['email' => 'autre.telephone@example.test', 'phone' => '+33 6 12 34 56 78'])->assertSessionHasNoErrors();
        $this->assertSame('+33612345678', User::where('email', 'autre.telephone@example.test')->sole()->phone);
    }

    public function test_an_unusable_phone_is_refused_with_a_clear_message(): void
    {
        $this->register(['phone' => 'pas un numéro'])
            ->assertRedirect(route('register'))
            ->assertSessionHasErrors(['phone' => 'Ce numéro de téléphone n’est pas valide. Saisissez votre numéro de mobile, sans l’indicatif.']);
        $this->assertSame(0, User::where('email', 'amina.telephone@example.test')->count());
    }
}
