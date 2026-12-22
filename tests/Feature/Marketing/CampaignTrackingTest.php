<?php

namespace Tests\Feature\Marketing;

use App\Models\CampaignDailyMetric;
use App\Models\User;
use App\Services\CampaignTracker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Mesure des campagnes de publicité : une visite arrivée par un lien d'annonce,
 * puis l'inscription et la demande publiée pendant cette même visite.
 */
class CampaignTrackingTest extends TestCase
{
    use RefreshDatabase;

    private const TAGS = ['utm_source' => 'google', 'utm_medium' => 'cpc', 'utm_campaign' => 'alternative-particuliers', 'utm_term' => 'alternative services'];

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        Mail::fake();
        Notification::fake();
        Storage::fake(config('filesystems.default', 'public'));
    }

    public function test_a_visit_from_an_ad_is_counted_once_and_its_tags_are_cleaned(): void
    {
        $this->get(route('landing.alternative', ['utm_source' => 'Google', 'utm_medium' => 'CPC', 'utm_campaign' => 'Alternative Été', 'utm_term' => 'alternative à un site']))->assertOk();
        // Recharger la page d'arrivée ne compte pas une seconde visite.
        $this->get(route('landing.alternative', ['utm_source' => 'Google', 'utm_medium' => 'CPC', 'utm_campaign' => 'Alternative Été', 'utm_term' => 'alternative à un site']))->assertOk();

        $this->assertDatabaseCount('campaign_daily_metrics', 1);
        $row = CampaignDailyMetric::firstOrFail();
        $this->assertSame(['visit', 'google', 'cpc', 'alternative-ete', 'alternative-a-un-site', 1],
            [$row->event_name, $row->source, $row->medium, $row->campaign, $row->term, $row->count]);
        $this->assertTrue($row->metric_date->isToday());
    }

    public function test_a_click_identifier_alone_names_the_source_and_is_never_stored(): void
    {
        $this->get(route('landing.alternative', ['gclid' => 'Cj0KCQiA-identifiant-de-clic']))->assertOk();

        $row = CampaignDailyMetric::firstOrFail();
        $this->assertSame(['google', 'cpc', '', ''], [$row->source, $row->medium, $row->campaign, $row->term]);
        $this->assertStringNotContainsString('identifiant', json_encode($row->getAttributes()));
        $this->assertStringNotContainsString('identifiant', json_encode(session(CampaignTracker::SESSION_KEY)));
    }

    public function test_admin_testing_an_ad_link_does_not_create_a_campaign_visit(): void
    {
        $this->withoutVite();
        $this->actingAs(User::factory()->principalAdmin()->create())
            ->get(route('tools.index', self::TAGS))->assertOk()->assertSessionMissing(CampaignTracker::SESSION_KEY);
        $this->assertDatabaseCount('campaign_daily_metrics', 0);
        $this->actingAs(User::factory()->create())->get(route('tools.index', self::TAGS))->assertOk();
        $this->assertDatabaseCount('campaign_daily_metrics', 1);
    }

    public function test_robots_and_visits_without_a_campaign_are_not_counted(): void
    {
        $this->withServerVariables(['HTTP_USER_AGENT' => 'AdsBot-Google (+http://www.google.com/adsbot.html)'])
            ->get(route('landing.alternative', self::TAGS))->assertOk();
        $this->assertDatabaseCount('campaign_daily_metrics', 0);

        $this->withServerVariables(['HTTP_USER_AGENT' => 'Mozilla/5.0 (Linux; Android 14) Chrome/130.0 Mobile Safari/537.36'])
            ->get(route('landing.alternative'))->assertOk();
        $this->get(route('landing.alternative', ['utm_campaign' => 'sans-source']))->assertOk();
        $this->assertDatabaseCount('campaign_daily_metrics', 0);
    }

    public function test_a_signup_during_the_visit_is_attributed_to_the_campaign(): void
    {
        $this->get(route('landing.alternative', self::TAGS))->assertOk();

        $this->post(route('register'), [
            'account_type' => 'particulier', 'firstname' => 'Amina', 'lastname' => 'Martin',
            'email' => 'amina.campagne@gmail.com', 'country' => 'France', 'city' => 'Paris',
            'password' => 'mot-de-passe-solide-2026', 'password_confirmation' => 'mot-de-passe-solide-2026',
            'terms' => '1', 'website_url' => '',
        ])->assertRedirect();

        $this->assertDatabaseHas('users', ['email' => 'amina.campagne@gmail.com']);
        $this->assertSame(1, $this->counted(CampaignTracker::SIGNUP_CLIENT));
        $this->assertSame(0, $this->counted(CampaignTracker::SIGNUP_PROVIDER));
        $this->assertSame(1, $this->counted(CampaignTracker::VISIT));
    }

    public function test_a_provider_signup_is_counted_apart_and_nothing_is_counted_without_a_campaign(): void
    {
        $provider = User::factory()->create(['account_type' => 'professionnel', 'user_type' => 'professionnel', 'is_service_provider' => true]);
        $tracker = app(CampaignTracker::class);

        // Sans campagne retenue pendant la visite : rien n'est compté.
        $this->get(route('landing.alternative.providers'))->assertOk();
        $tracker->recordSignup($provider, $this->requestWithCurrentSession());
        $this->assertDatabaseCount('campaign_daily_metrics', 0);

        $this->get(route('landing.alternative.providers', ['utm_source' => 'google', 'utm_medium' => 'cpc', 'utm_campaign' => 'alternative-prestataires']))->assertOk();
        $tracker->recordSignup($provider, $this->requestWithCurrentSession());

        $this->assertSame(1, $this->counted(CampaignTracker::SIGNUP_PROVIDER, 'alternative-prestataires'));
        $this->assertSame(0, $this->counted(CampaignTracker::SIGNUP_CLIENT, 'alternative-prestataires'));
    }

    public function test_a_published_demand_is_attributed_to_the_campaign(): void
    {
        $user = User::factory()->create();
        $payload = [
            'title' => 'Réparer une fuite sous l’évier', 'description' => 'Une fuite à réparer dans la cuisine.',
            'main_category' => 'Bricolage & Travaux', 'category' => 'Plombier', 'country' => 'France', 'city' => 'Paris',
            'desired_date' => now()->addDay()->toDateString(), 'time_window' => 'morning', 'price_type' => 'negotiable',
            'publication_confirmed' => '1', 'service_details' => ['work_scope' => 'repair', 'site_type' => 'house'],
        ];

        $this->actingAs($user)->get(route('landing.alternative', self::TAGS))->assertOk();
        $this->post(route('demand.store'), $payload)->assertSessionHasNoErrors()->assertRedirect();

        $this->assertDatabaseCount('ads', 1);
        $this->assertSame(1, $this->counted(CampaignTracker::DEMAND_PUBLISHED));
    }

    public function test_the_admin_report_shows_measured_results_and_ready_made_links(): void
    {
        $admin = User::factory()->delegatedAdmin('view_stats')->create();

        $html = $this->actingAs($admin)->get(route('admin.campaigns'))->assertOk()->getContent();
        $this->assertStringContainsString('data-campaigns-empty', $html);
        $this->assertStringContainsString('Campagnes de publicité', $html);
        // Les adresses prêtes à coller gardent « {keyword} », que Google Ads remplace au clic.
        $this->assertStringContainsString(e(route('landing.alternative').'?utm_source=google&utm_medium=cpc&utm_campaign=alternative-particuliers&utm_term={keyword}'), $html);
        $this->assertStringContainsString(e(route('landing.alternative.providers').'?utm_source=google&utm_medium=cpc&utm_campaign=alternative-prestataires&utm_term={keyword}'), $html);

        foreach ([['visit', 12, today()], ['signup_client', 3, today()], ['demand_published', 2, today()->subDays(3)], ['visit', 40, today()->subDays(60)]] as [$event, $count, $date]) {
            CampaignDailyMetric::create(['metric_date' => $date, 'event_name' => $event, 'source' => 'google', 'medium' => 'cpc',
                'campaign' => 'alternative-particuliers', 'term' => 'alternative-services', 'count' => $count]);
        }

        $html = $this->get(route('admin.campaigns'))->assertOk()->getContent();
        $this->assertStringNotContainsString('data-campaigns-empty', $html);
        $cells = preg_replace('/\s+/', ' ', strip_tags($this->between($html, '<tbody>', '</tbody>')));
        $this->assertStringContainsString('alternative-particuliers google · cpc alternative-services 12 3 0 2', $cells);

        // Sur 90 jours, la visite ancienne entre dans le total.
        $html = $this->get(route('admin.campaigns', ['period' => 90]))->assertOk()->getContent();
        $this->assertStringContainsString('Total Visites : 52 Inscriptions particuliers : 3 Inscriptions prestataires : 0 Demandes publiées : 2', preg_replace('/\s+/', ' ', strip_tags($this->between($html, '<tfoot', '</tfoot>'))));
    }

    public function test_the_admin_report_is_closed_to_other_members(): void
    {
        $this->get(route('admin.campaigns'))->assertRedirect();
        $response = $this->actingAs(User::factory()->create())->get(route('admin.campaigns'));
        $this->assertContains($response->getStatusCode(), [302, 403]);
        $this->assertStringNotContainsString('Campagnes de publicité', (string) $response->getContent());
    }

    private function counted(string $event, string $campaign = 'alternative-particuliers'): int
    {
        return (int) CampaignDailyMetric::where('event_name', $event)->where('campaign', $campaign)->sum('count');
    }

    /** Une requête qui porte la session de la visite en cours, comme dans un contrôleur. */
    private function requestWithCurrentSession(): Request
    {
        $request = Request::create('/');
        $request->setLaravelSession(app('session.store'));

        return $request;
    }

    private function between(string $html, string $start, string $end): string
    {
        $from = strpos($html, $start);
        $this->assertNotFalse($from, "« {$start} » introuvable.");

        return substr($html, $from, strpos($html, $end, $from) - $from);
    }
}
