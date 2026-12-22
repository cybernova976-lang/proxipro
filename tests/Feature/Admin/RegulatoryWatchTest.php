<?php

namespace Tests\Feature\Admin;

use App\Models\RegulatoryEvent;
use App\Models\RegulatorySource;
use App\Models\User;
use App\Services\RegulatoryWatch;
use App\Support\CommercialIdentity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RegulatoryWatchTest extends TestCase
{
    use RefreshDatabase;

    private const ORDER = 'https://www.legifrance.gouv.fr/eli/arrete/2026/12/27/TEST0000000A/jo/texte';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-12-22 10:00:00');
        Http::preventStrayRequests();
    }

    private function source(string $topic): string
    {
        return config('regulations.'.$topic.'.url');
    }

    private function table(string $next = '3,01', string $heading = 'Autres cas (professionnel)'): string
    {
        return "<title>Qu’est-ce que l’intérêt légal ?</title><article>
          <table><caption>Taux d’intérêt légal simple</caption><thead><tr><th>Particulier</th><th>$heading</th></tr></thead>
          <tbody><tr><td>2027</td><td>1<sup>er</sup> semestre</td><td>6,88 %</td><td>$next&nbsp;%</td></tr>
          <tr><td>2026</td><td>2<sup>e</sup> semestre</td><td>6,84 %</td><td>2,75 %</td></tr></tbody></table></article>";
    }

    private function article(string $topic, string $change = 'Version A'): string
    {
        $title = config('regulations.'.$topic.'.title');
        $tag = $topic === 'privacy' ? 'main' : 'article';

        return "<title>$title</title><$tag><h2>$title</h2><p>$change</p><p>".str_repeat('Contenu stable. ', 22)."</p><p>Fin</p></$tag>";
    }

    public function test_private_page_and_all_mutations_are_principal_only(): void
    {
        $this->get(route('admin.regulations.index'))->assertRedirect(route('login'));
        foreach ([User::factory()->create(), User::factory()->delegatedAdmin('view_stats', 'manage_settings')->create()] as $member) {
            $this->actingAs($member)->get(route('admin.regulations.index'))->assertForbidden();
            $this->post(route('admin.regulations.check', 'interest'))->assertForbidden();
            $this->post(route('admin.regulations.propose'))->assertForbidden();
            $this->post(route('admin.regulations.decide', 1))->assertForbidden();
        }
        $this->actingAs(User::factory()->principalAdmin()->create());
        foreach (['admin.dashboard', 'admin.tools'] as $name) {
            $this->get(route($name))->assertOk()->assertSee('Veille réglementaire')->assertDontSee('Vérifiez le taux');
        }
        $this->post(route('admin.regulations.check', 'unknown'))->assertNotFound();
        Http::assertNothingSent();
        $this->get(route('admin.regulations.index'))->assertOk()->assertSee('8,25 %')->assertSee('1er janvier 2027');
    }

    public function test_official_detection_requires_a_decision_and_takes_effect_only_in_the_correct_semester(): void
    {
        Http::fake([$this->source('interest') => Http::response($this->table())]);
        $admin = User::factory()->principalAdmin()->create();
        $this->actingAs($admin);
        foreach (range(1, 2) as $i) {
            $this->post(route('admin.regulations.check', 'interest'))->assertSessionHas('success');
        }
        $pending = RegulatoryEvent::where('state', 'pending')->sole();
        $this->assertSame(301, $pending->rate);
        $this->assertSame('2027-S1', $pending->period);
        $this->assertNull(RegulatoryEvent::effectiveRate('2027-S1'));
        $this->get(route('admin.regulations.index', ['vue' => 'examen']))->assertOk()->assertSee('3,01 %')->assertSee('9,03 %');
        $url = route('admin.regulations.decide', $pending);
        $fields = ['decision' => 'approve', 'reference' => self::ORDER, 'confirmed' => '1'];
        $this->post($url, ['decision' => 'approve', 'reference' => self::ORDER])->assertSessionHasErrors('confirmed');
        $this->post($url, ['reference' => config('commercial.legal_interest.2026-S2.1').'?ref=1'] + $fields)->assertSessionHasErrors('reference');
        $this->post($url, ['confirmed' => '0'] + $fields)->assertSessionHasErrors('confirmed');
        $this->post($url, ['reference' => 'https://www.legifrance.gouv.fr.example.test/'] + $fields)->assertSessionHasErrors('reference');
        $this->post($url, ['rate' => 900] + $fields)->assertSessionHas('success');
        $this->assertSame(301, RegulatoryEvent::effectiveRate('2027-S1')->rate);
        $this->assertSame($admin->id, $pending->refresh()->reviewer_id);
        $this->assertSame(8.25, CommercialIdentity::penaltyFloor());
        $this->post($url, $fields)->assertSessionHasErrors('decision');
        $this->get(route('admin.regulations.index', ['vue' => 'historique', 'theme' => 'interest']))
            ->assertOk()->assertSee(self::ORDER, false)->assertSee('3,01 %');
        $this->travelTo('2027-01-01 10:00:00');
        $this->assertSame(9.03, CommercialIdentity::penaltyFloor());
        $this->travelTo('2027-07-01 10:00:00');
        $this->assertNull(CommercialIdentity::penaltyFloor());
    }

    public function test_a_proposal_cannot_be_applied_after_a_revision_or_after_dismissal(): void
    {
        Http::fake([$this->source('interest') => Http::sequence()->push($this->table())->push($this->table('3,04'))->push($this->table('3,04'))]);
        $watch = app(RegulatoryWatch::class);
        $watch->check('interest');
        $previous = RegulatoryEvent::where('state', 'pending')->sole();
        $watch->check('interest');
        $this->actingAs(User::factory()->principalAdmin()->create());
        $this->assertSame('superseded', $previous->refresh()->state);
        $this->post(route('admin.regulations.decide', $previous), [
            'confirmed' => 1, 'decision' => 'approve', 'reference' => self::ORDER,
        ])->assertSessionHasErrors('decision');
        $next = RegulatoryEvent::where('state', 'pending')->sole();
        $this->post(route('admin.regulations.decide', $next), ['decision' => 'dismiss'])->assertSessionHasErrors('note');
        $this->post(route('admin.regulations.decide', $next), ['decision' => 'dismiss', 'note' => 'Écart constaté'])->assertSessionHas('success');
        $watch->check('interest');
        $this->assertSame(0, RegulatoryEvent::where('state', 'pending')->count());
        $this->assertSame('Écart constaté', $next->refresh()->note);
        $this->travelTo('2027-01-05');
        $this->assertNull(CommercialIdentity::penaltyFloor());
    }

    public function test_manual_proposal_and_correction_are_separate_from_validation_and_keep_history(): void
    {
        $this->actingAs(User::factory()->principalAdmin()->create());
        $url = route('admin.regulations.propose');
        $fields = ['period' => '2027-S1', 'rate' => '3,02', 'reference' => self::ORDER];
        $this->post($url, ['reference' => config('commercial.legal_interest.2026-S2.1')] + $fields)->assertSessionHasErrors('reference');
        foreach (['reference' => 'http://localhost/test', 'period' => '2026-S1', 'rate' => '1.002'] as $key => $value) {
            $this->post($url, [$key => $value] + $fields)->assertSessionHasErrors($key);
        }
        $this->post($url, $fields)->assertSessionHas('success');
        $this->post($url, $fields)->assertSessionHasErrors('period');
        $this->assertNull(RegulatoryEvent::effectiveRate('2027-S1'));
        $pending = RegulatoryEvent::where('state', 'pending')->sole();
        $this->post(route('admin.regulations.decide', $pending), ['decision' => 'approve', 'confirmed' => 1])->assertSessionHas('success');
        $this->post($url, ['rate' => '3.05'] + $fields)->assertSessionHas('success');
        $this->assertSame(302, RegulatoryEvent::effectiveRate('2027-S1')->rate);
        $second = RegulatoryEvent::where('state', 'pending')->sole();
        $this->post(route('admin.regulations.decide', $second), ['decision' => 'approve', 'confirmed' => 1])->assertSessionHas('success');
        $this->assertSame(305, RegulatoryEvent::effectiveRate('2027-S1')->rate);
        $this->assertSame(302, $pending->refresh()->rate);
        Http::assertNothingSent();
    }

    public function test_daily_sampling_detects_changed_text_but_ignores_markup_and_never_automates_a_rule_change(): void
    {
        $responses = [];
        foreach (config('regulations') as $topic => $spec) {
            $html = $topic === 'interest' ? $this->table('3,02') : $this->article($topic);
            $responses[$spec['url']] = Http::sequence()->push($html)->push(str_replace('<p>', '<p id="random">', $html))
                ->push($topic === 'vat' ? $this->article($topic, 'Nouveau seuil') : $html);
        }
        Http::fake($responses);
        $this->artisan('regulations:check --due')->assertSuccessful();
        $this->artisan('regulations:check --due')->assertSuccessful();
        Http::assertSentCount(count($responses));
        $this->travel(1)->day();
        $this->artisan('regulations:check --due')->assertSuccessful();
        $this->assertSame(0, RegulatoryEvent::where('topic', 'vat')->where('state', 'pending')->count());
        $this->travel(1)->day();
        $this->artisan('regulations:check --due')->assertSuccessful();
        $event = RegulatoryEvent::where('topic', 'vat')->where('state', 'pending')->sole();
        $this->assertStringContainsString('Nouveau seuil', $event->summary);
        $this->actingAs(User::factory()->principalAdmin()->create())->post(route('admin.regulations.decide', $event),
            ['decision' => 'approve', 'confirmed' => 1, 'note' => 'Actualiser le guide', 'rate' => 777])->assertSessionHas('success');
        $this->assertSame('approved', $event->refresh()->state);
        $this->assertNull($event->rate);
        $this->assertSame(8.25, CommercialIdentity::penaltyFloor());
    }

    public function test_outages_and_wrong_rate_columns_keep_the_previous_reading_and_recover(): void
    {
        Http::fake([$this->source('interest') => Http::sequence()->push($this->table())
            ->push('', 503)->push('', 503)->push($this->table('8,31', 'Particuliers'))
            ->push($this->table('illisible'))->push($this->table())]);
        $watch = app(RegulatoryWatch::class);
        $this->assertTrue($watch->check('interest'));
        $snapshot = RegulatorySource::find('interest')->snapshot;
        foreach (range(1, 4) as $i) {
            $this->assertFalse($watch->check('interest'));
            $this->assertSame($snapshot, RegulatorySource::find('interest')->snapshot);
        }
        $this->assertSame(3, RegulatoryEvent::where('state', 'incident')->count());
        $this->assertTrue($watch->check('interest'));
        $this->assertNull(RegulatorySource::find('interest')->issue);
        $this->assertSame(1, RegulatoryEvent::where('state', 'recovered')->count());
        $this->assertSame(301, RegulatoryEvent::where('state', 'pending')->sole()->rate);
    }
}
