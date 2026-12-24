<?php

namespace Tests\Feature\Pro;

use App\Models\User;
use App\Services\CompanyRegister;
use App\Support\CommercialIdentity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class CompanyRegisterTest extends TestCase
{
    use RefreshDatabase;

    private const OFFICE = ['siret' => '73282932000074', 'adresse' => '7 rue Exemple', 'etat_administratif' => 'A'];
    private const RECORD = ['nom_complet' => 'Lou Exemple', 'nature_juridique' => '1000',
        'siren' => '732829320', 'etat_administratif' => 'A', 'siege' => self::OFFICE];

    public function test_registry_is_read_only_and_an_individual_is_not_assumed_to_be_micro(): void
    {
        Http::preventStrayRequests();
        Http::fake(['recherche-entreprises.api.gouv.fr/*' => Http::response(['results' => [self::RECORD]])]);
        $admin = User::factory()->delegatedAdmin()->create();
        $before = $admin->fresh()->getRawOriginal();
        $this->getJson(route('tool-documents.company', ['732829320', 'details' => 1]))
            ->assertOk()->assertJsonPath('company.siret', self::OFFICE['siret'])->assertJsonPath('company.form', 'EI')
            ->assertJsonMissingPath('company.tva_number');
        $this->assertSame($before, $admin->fresh()->getRawOriginal());
        $member = User::factory()->completeForVerification()->create(['account_type' => 'professionnel', 'business_type' => 'entreprise', 'pro_status' => 'active']);
        $this->actingAs($member)->put(route('pro.account-status.update'), ['pro_status' => 'ei',
            'siret' => self::OFFICE['siret'], 'company_name' => self::RECORD['nom_complet']])->assertSessionHasNoErrors();
        $this->assertSame('EI', CommercialIdentity::defaults($member->fresh())['legal_form']);
        $this->assertSame('active', $member->fresh()->pro_status);
        $member->update(['pro_status' => 'inactive']);
        $this->assertTrue($member->fresh()->isIndividualBusiness());
        $this->get(route('pro.account-status'))->assertSee('value="ei" checked', false)->assertSee('Vérifier dans l’annuaire');
        $this->put(route('pro.account-status.update'), ['pro_status' => 'entreprise'])->assertSessionHasNoErrors();
        $this->assertFalse($member->fresh()->isIndividualBusiness());
        $this->assertSame('inactive', $member->fresh()->pro_status);
    }

    public function test_unknown_closed_non_public_or_unavailable_data_cannot_prefill_an_identity(): void
    {
        Http::preventStrayRequests();
        $responses = Http::fakeSequence();
        foreach ([
            ['siren' => '123456789'],
            ['statut_diffusion' => 'P'],
            ['siege' => ['siret' => '73282932000001'] + self::OFFICE],
            ['siege' => ['etat_administratif' => 'F'] + self::OFFICE],
            ['etat_administratif' => 'C'],
        ] as $override) {
            $responses->push(['results' => [$override + self::RECORD]]);
        }
        $responses->push([], 503);
        $this->assertSame('invalid', CompanyRegister::lookup('123456789')['status']);
        foreach (['unknown', 'unknown', 'unknown', 'closed', 'closed', 'unavailable'] as $expected) {
            $this->assertSame(['company' => null, 'status' => $expected], CompanyRegister::lookup(self::OFFICE['siret']));
        }
        Http::assertSentCount(6);
    }
}
