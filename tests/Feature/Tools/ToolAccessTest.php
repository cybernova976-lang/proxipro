<?php

namespace Tests\Feature\Tools;

use App\Models\Setting;
use App\Models\ToolDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class ToolAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Mail::fake();
        $this->withCredentials()->withCookie(ToolDocument::COOKIE, str_repeat('k', 64));
    }

    private function download(string $tool, string $input, string $result, int $pages = 1): void
    {
        $this->postJson(route('tool-download.store'), [
            'tool' => $tool, 'fingerprint' => hash('sha256', $input), 'pages' => $pages,
        ])->assertStatus(in_array($result, ['login', 'subscribe'], true) ? 403 : 200)
            ->assertExactJson(['status' => $result]);
    }

    public function test_guest_and_member_share_two_distinct_documents_across_both_editors(): void
    {
        foreach (['pdf-form', 'pdf-editor', 'word-image', 'pdf-image', 'pdf-converter', 'image-pdf', 'image-converter'] as $tool) {
            $this->get(route('tools.'.$tool))->assertOk()->assertSee('id="tool-access"', false)
                ->assertDontSee('Premier PDF offert')->assertDontSee('deuxième document')
                ->assertDontSee('troisième document')->assertDontSee('fichiers par jour')
                ->assertDontSee('Conditions de téléchargement')->assertDontSee('quota gratuit');
        }
        $this->download('pdf-form', 'one', 'free');
        $this->download('pdf-editor', 'one', 'repeat');
        $this->download('pdf-editor', 'two', 'login');
        $this->download('pdf-form', 'two', 'login');
        $user = User::factory()->create();
        $this->actingAs($user);
        $this->download('pdf-form', 'two', 'free');
        $this->download('pdf-editor', 'three', 'subscribe');
        $this->withCookie(ToolDocument::COOKIE, str_repeat('l', 64));
        $this->download('pdf-form', 'two', 'repeat');
        $this->download('pdf-editor', 'one', 'repeat');
        $this->download('pdf-form', 'three', 'subscribe');
        $sub = $user->proSubscriptions()->create([
            'plan' => 'monthly', 'amount' => 9.99, 'status' => 'active',
            'starts_at' => now()->subMinute(), 'ends_at' => now()->addMonth(),
        ]);
        $this->get(route('tools.pdf-form'))->assertOk()->assertDontSee('Conditions de téléchargement');
        $this->download('pdf-form', 'three', 'premium');
        $this->download('pdf-converter', 'large', 'premium', 25);
        $sub->update(['status' => 'expired']);
        $this->download('pdf-editor', 'four', 'subscribe');
        $this->actingAs(User::factory()->create());
        $this->download('pdf-form', 'four', 'free');
        $this->download('pdf-form', 'five', 'free');
        $this->download('pdf-form', 'six', 'subscribe');
    }

    public function test_daily_conversions_and_large_files_are_separate_from_pdf_edits(): void
    {
        $this->download('pdf-form', 'form', 'free');
        $this->download('pdf-image', 'pdf', 'standard', 20);
        $this->download('pdf-converter', 'pdf', 'repeat', 20);
        $this->download('image-pdf', 'batch', 'standard', 9);
        $this->download('image-converter', 'eleven', 'free');
        $this->download('word-image', 'twelve', 'login');
        $this->actingAs($user = User::factory()->create());
        $this->download('word-image', 'twelve', 'free');
        $this->download('pdf-image', 'thirteen', 'subscribe');
        $this->travel(1)->days();
        $this->flushSession();
        $this->actingAs($user);
        $this->download('pdf-image', 'thirteen', 'standard', 20);
        $this->download('pdf-image', 'fourteen', 'subscribe', 21);
        $this->download('pdf-editor', 'edit', 'free');
        $this->download('pdf-form', 'more', 'subscribe');
    }

    public function test_large_file_threshold_applies_even_on_the_first_day(): void
    {
        $this->download('pdf-converter', 'one', 'free', 21);
        $this->download('pdf-image', 'two', 'login', 21);
        $this->download('pdf-image', 'small', 'standard', 20);
        $this->actingAs(User::factory()->create());
        $this->download('pdf-converter', 'two', 'free', 21);
        $this->download('pdf-image', 'three', 'subscribe', 21);
        $this->download('image-converter', 'small image', 'standard');
    }

    public function test_no_file_or_filename_is_accepted_or_raw_fingerprint_persisted(): void
    {
        $data = ['tool' => 'pdf-form', 'pages' => 3, 'fingerprint' => hash('sha256', 'doc')];
        foreach ([['tool' => 'pdf-compressor'], ['tool' => 'index'], ['pages' => 0], ['name' => 'test'], ['fingerprint' => 'x']] as $bad) {
            $this->postJson(route('tool-download.store'), $bad + $data)->assertStatus(422);
        }
        $this->assertDatabaseCount('tool_download_limits', 0);
        $this->download('pdf-form', 'doc', 'free');
        $this->assertStringNotContainsString($data['fingerprint'], DB::table('tool_download_limits')->value('documents'));
        $this->travel(370)->days();
        $this->download('pdf-editor', 'another', 'free');
    }

    public function test_login_keeps_the_tool_and_feed_depends_on_the_account(): void
    {
        $user = User::factory()->create(['password' => 'example-password-2026', 'is_active' => true,
            'account_type' => 'particulier', 'user_type' => 'particulier', 'is_service_provider' => false]);
        $this->withSession(['url.intended' => route('feed')])->get(route('login', ['from_tool' => 'index']))->assertOk();
        $this->post(route('login'), ['email' => $user->email, 'password' => 'example-password-2026'])
            ->assertSessionHasNoErrors()->assertRedirect(route('tools.index'));
        $this->get(route('tools.index'))->assertOk()->assertSee('Fil particulier')->assertSee('mode=client');
        $this->get(route('register', ['from_tool' => 'word-image']))->assertRedirect(route('tools.word-image'));
        $this->get(route('login', ['from_tool' => 'pdf-editor', 'reprise' => 1]))
            ->assertRedirect(route('tools.pdf-editor').'#reprendre-le-document');
        $user->forceFill(['is_service_provider' => true])->save();
        $this->actingAs($user)->get(route('tools.pdf-editor'))->assertOk()->assertSee('Fil prestataire')->assertSee('mode=provider');
        $this->getJson(route('tool-download.session'))->assertOk()->assertJson(['member' => true, 'label' => 'Fil prestataire']);
    }

    public function test_header_keeps_the_commercial_draft_in_tools_without_starting_the_trial(): void
    {
        $user = User::factory()->create(['password' => 'example-password-2026', 'is_active' => true]);
        $this->get(route('tools.create-quote'))->assertOk()->assertSee('stay=1');
        $this->post(route('tool-documents.draft', ['quote', 'login', 'stay' => 1]), [
            'subject' => 'Plan de jardin', 'items' => [['description' => 'Ligne à compléter']],
        ])->assertRedirect(route('login'));
        $draft = ToolDocument::sole();
        $this->get(route('login'))->assertOk();
        $this->post(route('login'), ['email' => $user->email, 'password' => 'example-password-2026'])
            ->assertRedirect(route('tool-documents.edit', $draft));
        $this->get(route('tool-documents.edit', $draft))->assertOk()->assertSee('Ligne à compléter')->assertSee('Fil particulier');
        $this->assertSame($user->id, $draft->refresh()->user_id);
        $this->assertDatabaseCount('document_trials', 0);
    }

    public function test_registration_and_email_confirmation_return_to_the_form_with_independent_choices(): void
    {
        Setting::set('email_verification_enabled', '1');
        $this->get(route('register', ['from_tool' => 'pdf-form']))->assertOk()
            ->assertSee('name="newsletter"', false)->assertSee('name="offers"', false)
            ->assertDontSee('value="1" checked', false);
        $email = 'tools@example.test';
        $this->post(route('register'), [
            'account_type' => 'particulier', 'firstname' => 'Anne', 'lastname' => 'Martin',
            'email' => $email, 'country' => 'Mayotte', 'city' => 'Mamoudzou',
            'password' => 'exemple-password-2026', 'password_confirmation' => 'exemple-password-2026',
            'terms' => '1', 'website_url' => '', 'offers' => '1',
        ])->assertSessionHasNoErrors()->assertRedirect(route('verification.code.show', ['email' => $email]));
        $user = User::where('email', $email)->firstOrFail();
        $this->assertTrue($user->offers_subscribed);
        $this->assertFalse($user->newsletter_subscribed);
        $user->forceFill(['email_verification_code' => Hash::make('123456')])->save();
        $this->post(route('verification.code.verify'), ['email' => $email, 'code' => '123456'])
            ->assertRedirect(route('tools.pdf-form'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_google_terms_and_unsubscribe_keep_the_preferences_separate(): void
    {
        $user = User::factory()->create(['provider' => 'google', 'provider_id' => 'test-member',
            'terms_accepted_at' => null, 'accepted_terms_version_id' => null]);
        $this->actingAs($user)->get(route('terms.accept.show'))->assertOk()
            ->assertSee('name="newsletter"', false)->assertSee('name="offers"', false);
        $this->withSession(['url.intended' => route('tools.pdf-image')])
            ->post(route('terms.accept.store'), ['accept' => '1', 'newsletter' => '1', 'offers' => '1'])
            ->assertRedirect(route('tools.pdf-image'));
        $url = URL::signedRoute('offers.unsubscribe', ['user' => $user]);
        $this->get($url)->assertOk();
        $this->assertTrue($user->refresh()->offers_subscribed);
        $this->post($url)->assertRedirect();
        $this->assertFalse($user->refresh()->offers_subscribed);
        $this->assertTrue($user->newsletter_subscribed);
    }
}
