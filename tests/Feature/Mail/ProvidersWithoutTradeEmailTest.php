<?php

namespace Tests\Feature\Mail;

use App\Models\ManagedEmail;
use App\Models\User;
use App\Models\UserService;
use App\Support\DemandPublicationContinuation;
use App\Support\LaunchEmailTemplates;
use App\Support\ManagedEmailAudience;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Le Studio e-mail sait isoler les prestataires qui n'ont déclaré aucun métier,
 * pour les inviter à en choisir un. Rien ne part sans validation.
 */
class ProvidersWithoutTradeEmailTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $individual;

    private User $withLegacyTrade;

    private User $withSkill;

    private User $withPausedSkill;

    private User $proWithoutTrade;

    private User $providerWithoutTrade;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => 'admin', 'is_active' => true, 'name' => 'Administrateur']);
        $this->individual = $this->account(['name' => 'Paul Particulier']);
        $this->withLegacyTrade = $this->account($this->professional(['name' => 'Ancien Profil', 'profession' => 'Plombier']));
        $this->withSkill = $this->account($this->professional(['name' => 'Atelier Compétent']));
        $this->skill($this->withSkill, true);
        // Une compétence en pause reste un métier déclaré : ce compte n'est pas « sans métier ».
        $this->withPausedSkill = $this->account($this->professional(['name' => 'Atelier En Pause']));
        $this->skill($this->withPausedSkill, false);
        $this->proWithoutTrade = $this->account($this->professional(['name' => 'Société Sans Métier']));
        $this->providerWithoutTrade = $this->account(['name' => 'Prestataire Sans Métier', 'is_service_provider' => true]);
        // Adresse non confirmée : le compte n'est pas joignable, il n'est donc ni listé ni compté.
        $this->account($this->professional(['name' => 'Adresse Non Confirmée', 'email_verified_at' => null]));
    }

    public function test_the_studio_marks_and_counts_reachable_providers_without_any_trade(): void
    {
        $response = $this->actingAs($this->admin)->get(route('admin.emails.create', ['type' => 'service']))->assertOk()
            ->assertSee('Prestataires sans métier')
            ->assertSee('data-joignables="sans-metier">2<', false)
            ->assertSee('data-initial-filter="tous"', false)
            ->assertDontSee('Adresse Non Confirmée');

        $html = $response->getContent();
        foreach ([$this->proWithoutTrade, $this->providerWithoutTrade] as $user) {
            $this->assertMatchesRegularExpression($this->row($user, '1'), $html, "{$user->name} devrait être marqué sans métier.");
        }
        foreach ([$this->individual, $this->withLegacyTrade, $this->withSkill, $this->withPausedSkill, $this->admin] as $user) {
            $this->assertMatchesRegularExpression($this->row($user, '0'), $html, "{$user->name} ne devrait pas être marqué sans métier.");
        }
        // Sans modèle, personne n'est coché d'avance.
        $this->assertSame(0, preg_match_all('/name="recipients\[\]" value="\d+" checked/', $html));
    }

    public function test_the_template_opens_the_studio_on_those_providers_only_and_sells_nothing(): void
    {
        $response = $this->actingAs($this->admin)
            ->get(route('admin.emails.create', ['modele' => 'prestataires-sans-metier']))->assertOk()
            ->assertSee('name="type" value="service"', false)
            ->assertSee('Votre profil Prokejem n’a pas encore de métier')
            ->assertSee('Choisissez votre métier pour être trouvé')
            ->assertSee('data-initial-filter="sans-metier"', false)
            ->assertSee('prestataires sans métier présélectionnés');

        $html = $response->getContent();
        preg_match_all('/name="recipients\[\]" value="(\d+)" checked/', $html, $checked);
        $this->assertEqualsCanonicalizing(
            [$this->proWithoutTrade->id, $this->providerWithoutTrade->id],
            array_map('intval', $checked[1])
        );

        $template = LaunchEmailTemplates::get('prestataires-sans-metier');
        $this->assertSame(ManagedEmailAudience::SERVICE, $template['type']);
        $this->assertNotContains('comparison', array_column($template['blocks'], 'type'));
        // Le bouton clôt le message et mène à « Mes compétences » en passant par la connexion.
        $button = collect($template['blocks'])->last();
        $this->assertSame('button', $button['type']);
        $this->assertSame('Me connecter et choisir mon métier', $button['label']);
        $this->assertSame(route('login', ['continue' => 'skills']), $button['url']);

        // Message de service : ni prix, ni offre payante, ni promesse chiffrée.
        $text = collect($template['blocks'])->map(fn ($block) => $block['text'] ?? $block['label'] ?? '')->implode(' ');
        foreach (['Premium', 'abonnement', 'Sponsorisé', '€', 'gratuit'] as $word) {
            $this->assertStringNotContainsStringIgnoringCase($word, $text);
        }
        $this->assertDoesNotMatchRegularExpression('/\d+\s*(clients|demandes|%)/u', $text);
    }

    public function test_preparing_the_message_creates_pending_emails_for_them_only_and_sends_nothing(): void
    {
        Mail::fake();
        $recipients = [$this->proWithoutTrade->id, $this->providerWithoutTrade->id];

        $this->actingAs($this->admin)->post(route('admin.emails.store'), [
            'type' => 'service',
            'subject' => 'Votre profil Prokejem n’a pas encore de métier',
            'headline' => 'Choisissez votre métier pour être trouvé',
            'body' => 'Votre profil n’indique pas encore votre métier.',
            'cta_label' => 'Choisir mon métier',
            'cta_url' => route('service-provider.mes-services'),
            'audience' => 'selected',
            'recipients' => $recipients,
        ])->assertRedirect(route('admin.emails.index'));

        $prepared = ManagedEmail::all();
        $this->assertEqualsCanonicalizing($recipients, $prepared->pluck('user_id')->all());
        $this->assertSame([ManagedEmail::STATUS_PENDING], $prepared->pluck('status')->unique()->values()->all());
        $this->assertSame([ManagedEmailAudience::SERVICE], $prepared->pluck('type')->unique()->values()->all());
        Mail::assertNothingSent();
        Mail::assertNothingQueued();
    }

    public function test_the_button_signs_the_provider_in_then_opens_the_skills_page(): void
    {
        $link = route('login', ['continue' => 'skills']);
        $skills = route('service-provider.mes-services');

        // Déconnecté : la page de connexion s'affiche, et la connexion mène à « Mes compétences ».
        $this->get($link)->assertOk()
            ->assertSessionHas(DemandPublicationContinuation::SKILLS_SESSION_KEY, true);
        $this->post(route('login.attempt'), ['email' => $this->proWithoutTrade->email, 'password' => 'password'])
            ->assertRedirect($skills)
            ->assertSessionMissing(DemandPublicationContinuation::SKILLS_SESSION_KEY);
        $this->assertAuthenticatedAs($this->proWithoutTrade);
        $this->get($skills)->assertOk()->assertSee('Ajouter une compétence');

        // Déjà connecté : le bouton ouvre directement la page, une seule fois.
        $this->get($link)->assertRedirect($skills)
            ->assertSessionMissing(DemandPublicationContinuation::SKILLS_SESSION_KEY);

        // Sans ce lien, une connexion mène toujours à l'accueil.
        $this->post(route('logout'));
        $this->assertGuest();
        $this->get(route('login'))->assertOk()->assertSessionMissing(DemandPublicationContinuation::SKILLS_SESSION_KEY);
        $this->post(route('login.attempt'), ['email' => $this->proWithoutTrade->email, 'password' => 'password'])
            ->assertRedirect(route('feed'));
    }

    public function test_another_intention_replaces_the_skills_destination_and_no_address_can_be_injected(): void
    {
        $this->get(route('login', ['continue' => 'skills']))->assertOk();
        $this->get(route('login', ['continue' => 'provider']))->assertOk()
            ->assertSessionMissing(DemandPublicationContinuation::SKILLS_SESSION_KEY)
            ->assertSessionHas(DemandPublicationContinuation::PROVIDER_SESSION_KEY, true);

        $this->get(route('login', ['continue' => 'skills', 'return_url' => 'https://example.org', 'redirect' => '//example.org']))->assertOk()
            ->assertSessionMissing(DemandPublicationContinuation::PROVIDER_SESSION_KEY);
        $this->post(route('login.attempt'), [
            'email' => $this->proWithoutTrade->email, 'password' => 'password', 'redirect' => 'https://example.org',
        ])->assertRedirect(route('service-provider.mes-services'));
    }

    private function account(array $attributes = []): User
    {
        return User::factory()->create($attributes + ['is_active' => true]);
    }

    private function professional(array $attributes = []): array
    {
        return $attributes + ['account_type' => 'professionnel', 'user_type' => 'professionnel', 'is_service_provider' => true];
    }

    private function skill(User $user, bool $active): void
    {
        UserService::create([
            'user_id' => $user->id,
            'main_category' => 'Bricolage & Travaux',
            'subcategory' => 'Plombier',
            'is_active' => $active,
        ]);
    }

    /** Ligne du destinataire dans le studio, avec sa marque « sans métier ». */
    private function row(User $user, string $flag): string
    {
        return '/data-sans-metier="'.$flag.'" data-type="[a-z]+"><input type="checkbox" name="recipients\[\]" value="'.$user->id.'"[ >]/';
    }
}
