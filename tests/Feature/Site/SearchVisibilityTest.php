<?php

namespace Tests\Feature\Site;

use App\Models\CampaignDailyMetric;
use App\Models\User;
use App\Services\CampaignTracker;
use App\Services\SearchVisibility;
use App\Support\SeoStructuredData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SearchVisibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_identity_is_consistent_and_social_profiles_are_not_invented(): void
    {
        config(['legal.registration_number' => '131 775 942', 'site.social' => [
            'linkedin' => 'https://linkedin.com.example.net/wrong', 'facebook' => 'https://facebook.com/',
        ]]);
        foreach (['homepage' => 'WebPage', 'about' => 'AboutPage'] as $name => $type) {
            $html = $this->get(route($name))->assertOk()->assertSee(route('press'), false)
                ->assertSee(SeoStructuredData::IDENTITY)->getContent();
            preg_match_all('~<script type="application/ld\+json">(.*?)</script>~s', $html, $matches);
            $graph = collect($matches[1])->map(fn ($value) => json_decode($value, true, flags: JSON_THROW_ON_ERROR))
                ->first(fn ($node) => isset($node['@graph'][0]['legalName']))['@graph'];
            [$entity, $website, $page] = $graph;
            $this->assertSame('Organization', $entity['@type']);
            $this->assertSame(['https://annuaire-entreprises.data.gouv.fr/entreprise/131775942'], $entity['sameAs']);
            $this->assertSame(rtrim(route('homepage'), '/').'/#organisation', $entity['@id']);
            $this->assertSame($entity['@id'], $website['publisher']['@id']);
            $this->assertSame($type, $page['@type']);
            $this->assertSame($entity['@id'], $page['about']['@id']);
        }
    }

    public function test_press_resources_and_sitemap_are_public_even_without_js(): void
    {
        $page = $this->get(route('press'))->assertOk()->assertSee('Présenter Prokejem')->assertSee('prokejem-qr.svg')
            ->assertSee('utm_source=whatsapp')->assertSee('utm_source=linkedin')->assertSee('utm_source=facebook')
            ->assertSee('prokejem-facebook.png')->assertSee('prokejem-services-couverture.png')
            ->assertSee('href="'.asset('images/brand/prokejem-linkedin.png').'" download', false)
            ->assertSee(route('services.index'), false)->assertSee(route('tools.index'), false);
        $cover = getimagesize(public_path('images/brand/prokejem-linkedin.png'));
        $this->assertSame([1512, 256, IMAGETYPE_PNG], array_slice($cover, 0, 3));
        preg_match('~data:text/plain;charset=utf-8;base64,([^"]+)~', $page->getContent(), $matches);
        $facts = base64_decode($matches[1], true);
        $this->assertStringContainsString('octobre 2026', $facts);
        $this->assertStringContainsString(config('site.support_email'), $facts);
        $this->assertStringContainsString(route('press'), $facts);
        $this->get(route('services.index'))->assertOk()->assertSee('ItemList');
        $xml = $this->get('/sitemap.xml')->assertOk()->getContent();
        $this->assertNotFalse(simplexml_load_string($xml));
        preg_match_all('~<loc>(.*?)</loc>~', $xml, $urls);
        $this->assertContains(route('press'), $urls[1]);
        $this->assertSame(array_unique($urls[1]), $urls[1]);
        $this->assertStringNotContainsString('utm_', $xml);
    }

    public function test_a_human_arrival_is_counted_once_and_separate_from_advertising(): void
    {
        $headers = ['User-Agent' => 'Mozilla/5.0', 'Referer' => 'https://gemini.google.com/app/private'];
        $this->get(route('press'), $headers)->assertOk();
        $this->get(route('tools.index'), $headers)->assertOk();
        $row = CampaignDailyMetric::sole();
        $this->assertSame(['gemini', 'ai', 'brand', 'press', 1], [$row->source, $row->medium, $row->campaign, $row->term, $row->count]);
        $this->assertTrue(app(CampaignTracker::class)->report(today(), today())->isEmpty());
        $this->flushSession();
        $this->get(route('tools.index'), ['User-Agent' => 'Mozilla/5.0', 'Referer' => 'https://www.google.fr/search?q=private'])->assertOk();
        $this->assertDatabaseHas('campaign_daily_metrics', ['source' => 'google', 'campaign' => 'tools', 'medium' => 'search', 'count' => 1]);
        $this->flushSession();
        $this->get(route('services.index', ['utm_source' => 'chatgpt.com']), ['User-Agent' => 'Mozilla/5.0'])->assertOk();
        $this->assertDatabaseHas('campaign_daily_metrics', ['source' => 'chatgpt', 'campaign' => 'services', 'medium' => 'ai']);
    }

    public function test_official_page_is_linked_from_the_site_and_the_identity_graph(): void
    {
        $facebook = 'https://www.facebook.com/profile.php?id=61597896760871';
        config(['site.social' => ['facebook' => $facebook, 'linkedin' => 'https://linkedin.com.example.net/wrong']]);
        foreach (['homepage', 'about', 'press', 'contact.index'] as $name) {
            $this->get(route($name))->assertOk()->assertSee('href="'.$facebook.'"', false)
                ->assertDontSee('linkedin.com.example.net');
        }
        $this->assertContains($facebook, SeoStructuredData::forPlatform()['@graph'][0]['sameAs']);
    }

    public function test_press_and_directory_arrivals_are_separate_from_social_and_ads(): void
    {
        $headers = ['User-Agent' => 'Mozilla/5.0'];
        $this->get(route('press'), $headers + ['Referer' => 'https://maddyness.com.example.org/'])->assertOk();
        $this->get(route('press', ['utm_source' => 'pagesjaunes', 'utm_medium' => 'paid']), $headers)->assertOk();
        $this->assertDatabaseMissing('campaign_daily_metrics', ['event_name' => SearchVisibility::EVENT]);

        foreach (['pagesjaunes' => 'pagesjaunes.fr', 'pepitestech' => 'lespepitestech.com',
            'jaimelesstartups' => 'jaimelesstartups.fr', 'maddyness' => 'maddyness.com',
            'outremers360' => 'outremers360.com'] as $source => $domain) {
            $this->flushSession();
            $this->get(route('homepage'), $headers + ['Referer' => "https://www.$domain/article?private=1"])->assertOk();
            $this->get(route('press'), $headers + ['Referer' => "https://$domain/"])->assertOk();
            $this->assertDatabaseHas('campaign_daily_metrics', ['event_name' => SearchVisibility::EVENT,
                'source' => $source, 'medium' => 'editorial', 'term' => 'homepage', 'count' => 1]);
        }
        $this->flushSession();
        $this->get(route('tools.index', ['utm_source' => 'maddyness', 'utm_medium' => 'press']), $headers)->assertOk();
        $this->flushSession();
        $this->get(route('services.index', ['utm_source' => 'facebook', 'utm_medium' => 'social', 'utm_campaign' => 'presentation']), $headers)->assertOk();
        $report = SearchVisibility::report(today(), today(), today()->subWeek());
        $this->assertSame(6, $report['channels']['editorial']['now']);
        $this->assertSame(1, $report['channels']['social']['now']);
        $this->assertSame(1, $report['sources']['maddyness']['values']['tools']);
    }

    public function test_direct_internal_marketing_robots_tests_and_admin_are_excluded(): void
    {
        $headers = ['User-Agent' => 'Mozilla/5.0', 'Referer' => 'https://google.fr/'];
        foreach ([['DNT' => '1'], ['Sec-GPC' => '1'], ['X-Prokejem-Test' => '1'], ['Purpose' => 'prefetch'],
            ['User-Agent' => 'Googlebot/2.1'], ['User-Agent' => 'OAI-SearchBot/1.0'],
            ['Referer' => ''], ['Referer' => 'https://google.fr.example.net/'], ['Referer' => route('about')]] as $extra) {
            $this->get(route('press'), $extra + $headers)->assertOk();
        }
        $this->get(route('login'), $headers)->assertOk();
        $this->get(route('press', ['utm_medium' => 'cpc', 'utm_source' => 'google']), $headers)->assertOk();
        $this->actingAs(User::factory()->principalAdmin()->create())->get(route('press'), $headers)->assertOk();
        $this->assertDatabaseMissing('campaign_daily_metrics', ['event_name' => SearchVisibility::EVENT]);
    }

    public function test_visibility_report_requires_statistics_privilege_and_compares_periods(): void
    {
        $url = route('admin.visibility', ['period' => 7]);
        $this->get($url)->assertRedirect();
        foreach ([User::factory()->create(), User::factory()->delegatedAdmin('manage_ads')->create()] as $member) {
            $this->assertContains($this->actingAs($member)->get($url)->status(), [302, 403]);
        }
        foreach ([0 => 2, 6 => 3, 7 => 8, 14 => 9] as $age => $count) {
            CampaignDailyMetric::create(['event_name' => SearchVisibility::EVENT, 'metric_date' => today()->subDays($age)->toDateString(),
                'source' => 'chatgpt', 'medium' => 'ai', 'campaign' => 'trades', 'count' => $count]);
        }
        $this->actingAs(User::factory()->delegatedAdmin('view_stats')->create())->get($url)
            ->assertOk()->assertSee('ChatGPT')->assertSee('export Google Search Console')
            ->assertViewHas('channels', fn ($channels) => $channels['ai']['now'] === 5 && $channels['ai']['before'] === 8)
            ->assertViewHas('sources', fn ($sources) => $sources->first()['values']['trades'] === 5);
    }
}
