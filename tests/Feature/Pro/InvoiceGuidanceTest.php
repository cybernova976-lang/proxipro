<?php

namespace Tests\Feature\Pro;

use App\Models\ElectronicDocument;
use App\Models\ProInvoice;
use App\Models\SuperPdpConnection;
use App\Models\User;
use App\Services\EInvoicing\PartnerAccess;
use App\Services\EInvoicing\PilotCandidate;
use App\Services\EInvoicing\TerritoryGuide;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class InvoiceGuidanceTest extends TestCase
{
    use RefreshDatabase;

    private const SALE = ['origin' => 'france', 'destination' => 'france', 'operation' => 'france',
        'client' => 'business', 'regime' => 'standard', 'type' => 'services'];

    private const OFFICE = ['siret' => '73282932000074', 'etat_administratif' => 'A'];

    private function professional(): User
    {
        return User::factory()->completeForVerification()->create(['account_type' => 'professionnel',
            'user_type' => 'professionnel', 'business_type' => 'entreprise', 'is_service_provider' => true,
            'pro_terms_accepted_at' => now(), 'pro_terms_version' => config('legal.pro_terms_version')]);
    }

    public function test_private_exercises_and_examples_have_no_invoice_or_network_effects(): void
    {
        Http::preventStrayRequests();
        Http::fake();
        $url = route('pro.einvoices.simulator');
        $this->get($url)->assertRedirect();
        $member = $this->professional();
        $this->actingAs($member)->get(route('pro.einvoices.index', ['tab' => 'demo']))->assertOk()->assertSee($url);
        $this->get($url)->assertOk()->assertSee('Atelier Indigo')->assertSee('Studio Horizon')
            ->assertSee('invoice-lab.js')->assertDontSee('api.superpdp')->assertDontSee($member->siret ?: 'INV-PRIVATE');
        $this->post($url)->assertStatus(405);
        $this->get(route('pro.einvoices.orientation'))->assertOk()->assertSee('Partir d’un exemple');
        $this->get(route('pro.einvoices.orientation', ['destination' => 'BE'] + self::SALE))
            ->assertOk()->assertSee('VIES')->assertSee('France métropolitaine → Belgique');
        foreach (['bad', ['france']] as $invalid) {
            $this->get(route('pro.einvoices.orientation', ['origin' => $invalid] + self::SALE))->assertStatus(422);
        }
        $this->assertSame(0, ProInvoice::count());
        $this->assertSame(0, ElectronicDocument::count());
        Http::assertNothingSent();
    }

    public function test_public_guide_prioritizes_creation_and_actual_progress_never_assumes_payment(): void
    {
        Http::fake();
        config(['einvoicing.controlled' => true]);
        $content = $this->get(route('tools.e-invoicing'))->assertOk()
            ->assertSee('Comment activer la facturation électronique ?')
            ->assertSee('après vérification de votre entreprise et accord de Prokejem')
            ->assertSee('Ouvrir mon espace Pro')
            ->assertDontSee('invoice-lab.js')->assertDontSee('Créer la facture fictive')
            ->assertSee('Créer une facture →')->assertSee('Voir pas à pas')->getContent();
        $this->assertSame(1, substr_count($content, 'id="parcours-facture"'));
        $doc = new ElectronicDocument(['circuit' => 'invoice', 'direction' => 'out', 'scope' => 'member']);
        foreach (['prepared' => 2, 'directory' => 3, 'fr:200' => 4, 'fr:203' => 5, 'fr:210' => 6, 'fr:211' => 7, 'fr:212' => 8] as $state => $index) {
            $doc->state = $state;
            $this->assertSame($index, \App\Services\EInvoicing\InvoiceProgress::locate($doc)['number']);
        }
        $doc->state = 'uncertain';
        $this->assertNull(\App\Services\EInvoicing\InvoiceProgress::locate($doc));
        $doc->fill(['circuit' => 'supplier', 'direction' => 'in', 'state' => 'incoming']);
        $this->assertNull(\App\Services\EInvoicing\InvoiceProgress::locate($doc));
        $this->assertDatabaseCount('electronic_documents', 0);
        Http::assertNothingSent();
    }

    public function test_territories_discriminate_partial_answers_and_examples(): void
    {
        foreach ([
            [[], 'invoice'],
            [['client' => 'individual'], 'consumer'],
            [['destination' => 'reunion', 'regime' => 'franchise'], 'invoice'],
            [['client' => 'public'], 'public'],
            [['client' => 'public', 'destination' => 'DE'], 'review'],
            [['client' => 'unknown'], 'review'],
            [['destination' => 'guyane'], 'international'],
            [['destination' => 'US'], 'international'],
            [['destination' => 'BE', 'regime' => 'eu', 'type' => 'goods'], 'international'],
            [['destination' => 'BE', 'regime' => 'eu'], 'review'],
            [['origin' => 'mayotte', 'destination' => 'mayotte', 'operation' => 'mayotte', 'regime' => 'local'], 'outside'],
            [['origin' => 'guyane'], 'review'],
            [['regime' => 'unknown'], 'review'],
            [['operation' => 'unknown'], 'review'],
            [['origin' => 'other'], 'review'],
        ] as [$changes, $expected]) {
            $this->assertSame($expected, TerritoryGuide::explain($changes + self::SALE)['route'], json_encode($changes));
        }
        $this->assertStringContainsString('acquisition', implode(' ', TerritoryGuide::explain(['origin' => 'mayotte'] + self::SALE)['notes']));
        $this->assertFalse(TerritoryGuide::explain(['destination' => 'GB'] + self::SALE)['europe']);
        $this->assertCount(26, array_filter(array_keys(TerritoryGuide::fields()['destination'][1]),
            fn ($country) => TerritoryGuide::explain(['destination' => $country] + self::SALE)['europe']));
    }

    public function test_read_only_preflight_excludes_administrators_and_never_enrols_anyone(): void
    {
        Http::preventStrayRequests();
        Http::fake(['recherche-entreprises.api.gouv.fr/*' => Http::response(['results' => [[
            'siren' => '732829320', 'nom_complet' => 'Atelier Test', 'nature_juridique' => '1000',
            'etat_administratif' => 'A', 'siege' => self::OFFICE,
        ]]])]);
        $admin = User::factory()->delegatedAdmin('view_stats')->create(['siret' => '732 829 320 00074',
            'account_type' => 'professionnel', 'business_type' => 'entreprise']);
        $principal = User::factory()->principalAdmin()->create();
        $original = $admin->fresh()->getRawOriginal();
        $url = route('admin.einvoices.preparation');
        $this->actingAs($admin)->get($url)->assertForbidden();
        $this->post($url, self::OFFICE)->assertForbidden();
        $this->actingAs($principal)->get($url)->assertOk()->assertSee('Lecture seule');
        $this->post($url, ['siret' => '12345'])->assertSee('14 chiffres du SIRET');
        Http::assertNothingSent();
        $this->post($url, self::OFFICE)->assertOk()->assertSee('Compte administrateur exclu')
            ->assertSee('diffère de celle du registre')->assertSee('adresse privée')
            ->assertDontSee($admin->email)->assertDontSee('view_stats');
        Http::assertSentCount(1);
        $this->assertSame(2, User::count());
        $this->assertSame($original, $admin->fresh()->getRawOriginal());
        $this->assertSame(0, SuperPdpConnection::count());
        $this->assertSame(0, DB::table('einvoice_pilot_decisions')->count());
        $separate = $this->professional();
        $separate->forceFill(['siret' => self::OFFICE['siret'], 'professional_form' => 'ei', 'email_verified_at' => now(), 'is_active' => true])->save();
        $result = PilotCandidate::assess(self::OFFICE['siret']);
        $this->assertTrue($result['admin'] && $result['separate'] && $result['aligned']);
        config(['einvoicing.partner.client_id' => 'demo-client', 'einvoicing.partner.secret' => 'fake-test-only',
            'einvoicing.partner.pilot_ids' => [(string) $admin->id, 'verify:'.$separate->id]]);
        $this->assertFalse(PartnerAccess::enabled($admin));
        $this->assertTrue(PartnerAccess::enabled($separate));
        $this->assertTrue(PartnerAccess::verificationOnly($separate));
    }
}
