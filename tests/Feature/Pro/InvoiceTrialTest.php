<?php

namespace Tests\Feature\Pro;

use App\Models\SuperPdpConnection as Link;
use App\Models\User;
use App\Services\EInvoicing\Example;
use App\Services\EInvoicing\PartnerAccess;
use App\Services\EInvoicing\PartnerGrants;
use App\Services\EInvoicing\PartnerOnboarding;
use App\Services\EInvoicing\PilotTrial;
use App\Services\DocumentAccess;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class InvoiceTrialTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $admin;

    private string $siren = '999999998';

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->completeForVerification()->create([
            'account_type' => 'professionnel', 'siret' => Example::invoice('sale')->seller_snapshot['siret'],
            'company_name' => 'Studio du Parc', 'identity_verified' => true, 'is_active' => true, 'email_verified_at' => now(),
        ]);
        $this->admin = User::factory()->principalAdmin()->create();
        config(['einvoicing.partner' => ['client_id' => 'pilot-local', 'secret' => 'fake-test',
            'pilot_ids' => [], 'send' => false, 'receive' => false,
            'reply' => false, 'report' => false, 'auto_sync' => false]]);
        Http::preventStrayRequests();
        Http::fake();
        $this->withoutExceptionHandling([\Illuminate\Auth\AuthenticationException::class, \Illuminate\Validation\ValidationException::class, \Symfony\Component\HttpKernel\Exception\HttpException::class, \Illuminate\Database\Eloquent\ModelNotFoundException::class]);
    }

    private function connection(bool $receive = true): Link
    {
        return Link::create(['user_id' => $this->owner->id, 'client_id' => 'pilot-local', 'company_id' => 71,
            'siren' => $this->siren, 'verified_siren' => $this->siren, 'expires_at' => now()->addHour(),
            'company_status' => 'verified', 'identity_status' => 'verified', 'addresses' => [],
            'request_reception' => $receive, 'tokens' => ['access' => 'never-display'], 'checked_at' => now()]);
    }

    private function admin(string $action, array $data = [])
    {
        return $this->actingAs($this->admin)->post(route('admin.einvoices.manage', $this->owner), $data + [
            'action' => $action, 'confirm' => 'on', 'siret' => $this->owner->siret,
        ] + ($action === 'invite' ? [] : ['revision' => PilotTrial::find($this->owner)->revision]));
    }

    private function join(): object
    {
        $this->admin('invite')->assertSessionHas('success');
        $this->actingAs($this->owner)->post(route('pro.trial.decide'), [
            'action' => 'accept', 'revision' => PilotTrial::find($this->owner)->revision, 'confirm' => 'on',
        ])->assertSessionHas('success');

        return PilotTrial::find($this->owner);
    }

    public function test_private_invitation_and_opt_in_start_only_one_document_trial_and_do_not_activate_premium(): void
    {
        $this->get(route('pro.trial.index'))->assertRedirect(route('login'));
        $this->get(route('login'))->assertSessionHas(\App\Models\ToolDocument::RESUME, 'invoice-trial');
        $this->actingAs($this->owner)->get(route('login'))->assertRedirect(route('pro.trial.index'));
        $this->actingAs($this->owner)->get(route('admin.einvoices.trials'))->assertForbidden();
        $this->post(route('admin.einvoices.manage', $this->owner), ['action' => 'invite'])->assertForbidden();
        $this->actingAs($this->admin)->post(route('admin.einvoices.trials'), ['search' => $this->owner->siret])
            ->assertOk()->assertSee('Studio du Parc')->assertSee('Afficher l’invitation');
        $this->admin('invite', ['siret' => '73282932000074'])->assertSessionHas('error');
        DocumentAccess::begin($this->owner);
        DB::table('document_trials')->update(['started_at' => now()->subDays(8)]);
        $this->assertTrue(DocumentAccess::for($this->owner)['readonly']);
        $this->admin('invite')->assertSessionHas('success');
        $this->admin('invite')->assertSessionHas('error');
        $this->get(route('admin.einvoices.trials'))->assertOk()->assertSee('Invitation en attente');
        $this->actingAs($this->owner)->get(route('pro.trial.index'))->assertOk()->assertSee('Démarrer mes 30 jours');
        $this->get(route('pro.einvoices.index'))->assertOk()->assertSee('Voir l’invitation');
        $this->assertTrue(DocumentAccess::for($this->owner)['readonly']);
        DB::table('einvoice_trials')->update(['invited_at' => now()->subDays(3)]);
        $data = ['action'=>'accept', 'revision'=>PilotTrial::find($this->owner)->revision];
        $this->post(route('pro.trial.decide'), $data)->assertSessionHasErrors('confirm');
        $this->post(route('pro.trial.decide'), $data + ['confirm'=>'on'])->assertSessionHas('success');
        $this->post(route('pro.trial.decide'), $data + ['confirm'=>'on'])->assertSessionHas('error');
        $this->assertFalse($this->owner->hasActiveProSubscription());
        $this->assertFalse(PartnerAccess::enabled($this->owner));
        $this->get(route('pro.trial.index'))->assertOk()->assertSee('Votre atelier')->assertSee('data-play',false);
        $this->assertSame(now()->addDays(30)->toDateString(), DocumentAccess::for($this->owner)['end']->toDateString());
        DB::table('einvoice_trials')->update(['ends_at'=>now()]);
        $this->assertTrue(DocumentAccess::for($this->owner)['readonly']);
        $this->assertFalse(DocumentAccess::begin($this->owner));
        $this->postJson(route('pro.trial.play'), ['sequence'=>0, 'action'=>'reset','revision'=>PilotTrial::find($this->owner)->revision])->assertForbidden();
        $this->assertDatabaseCount('einvoice_admissions', 0);
        $this->assertDatabaseCount('einvoice_grants', 0);
        Http::assertNothingSent();
    }

    public function test_simulation_resumes_on_account_without_proof_or_shared_client_data(): void
    {
        $trial = $this->join();
        $revision = $trial->revision;
        $url = route('pro.trial.play');
        $data = ['action'=>'save','sequence'=>0, 'service'=>'Retouche de photos', 'price'=>'42,50', 'quantity'=>2, 'revision'=>$revision];
        $other = User::factory()->completeForVerification()->create(['account_type'=>'professionnel','siret'=>'73282932000074']);
        $this->actingAs($other)->get(route('pro.trial.index'))->assertOk()->assertDontSee('data-play',false);
        $this->postJson($url, $data + ['user_id'=>$this->owner->id])->assertNotFound();
        $this->actingAs($this->owner)->postJson($url, ['service'=>'Données privées'] + $data)->assertUnprocessable();
        $this->postJson($url, $data)->assertOk()->assertJson(['sequence'=>1]);
        $this->postJson($url, $data)->assertConflict();
        $this->postJson($url, ['action'=>'confirm', 'sequence'=>1, 'revision'=>$revision])->assertUnprocessable();
        $this->get(route('pro.trial.index'))->assertOk()->assertSee('42,50');
        $actions = ['pack','missing','route','reject','edit','save','pack','route','timeout','reconcile',
            'switch','receive','refuse','switch','correct','save','pack','route','send','switch','receive','accept',
            'half','pay','switch','confirm','report'];
        foreach ($actions as $i=>$action) {
            $input = match ($action) {
                'switch' => ['role' => in_array($i,[10,19],true) ? 'buyer' : 'seller'],
                'refuse' => ['reason'=>'Prix à corriger'],
                'save' => $data,
                default => [],
            };
            $this->postJson($url, ['action'=>$action,'sequence'=>$i+1, 'revision'=>$revision] + $input)
                ->assertOk()->assertJson(['sequence'=>$i+2]);
        }
        $this->assertDatabaseHas('einvoice_trials', ['stage'=>'reported','completed'=>1, 'incidents'=>4, 'reserved_cents'=>0]);
        $this->post(route('pro.trial.feedback'), ['revision'=>$revision,'rating'=>5, 'feedback'=>'<b>Essai terminé</b>'])->assertSessionHas('success');
        $this->assertStringNotContainsString('Essai terminé', PilotTrial::find($this->owner)->feedback);
        $this->actingAs($other)->get(route('pro.trial.index'))->assertDontSee('42,50')->assertDontSee('Essai terminé');
        $this->actingAs($this->admin)->get(route('admin.einvoices.trials'))->assertOk()
            ->assertSee('Déclaration simulée')->assertSee('&lt;b&gt;Essai terminé&lt;/b&gt;', false)->assertDontSee('<b>Essai terminé</b>', false);
        $this->assertDatabaseCount('electronic_documents',0);
        $this->assertDatabaseCount('super_pdp_connections',0);
        Http::assertNothingSent();
    }

    public function test_stale_forms_suspension_changed_company_and_invitation_deadline_fail_closed(): void
    {
        $trial = $this->join();
        $this->admin('plan', ['limit_cents'=>205, 'permissions'=>['connect','reply']])->assertSessionHas('error');
        $this->admin('plan', ['limit_cents'=>205, 'permissions'=>array_keys(PilotTrial::SCOPES)])->assertSessionHas('success');
        $this->assertFalse(PilotTrial::permits($this->owner,'connect'));
        $this->admin('pause',['revision'=>$trial->revision])->assertSessionHas('error');
        $this->admin('pause')->assertSessionHas('success');
        $this->assertTrue(DocumentAccess::for($this->owner)['readonly']);
        $this->admin('resume')->assertSessionHas('success');
        $this->assertSame('[]',PilotTrial::find($this->owner)->permissions);
        $this->assertSame($trial->ends_at,PilotTrial::find($this->owner)->ends_at);
        $this->owner->forceFill(['siret'=>'73282932000074'])->save();
        $this->assertTrue(DocumentAccess::for($this->owner)['readonly']);
        $this->actingAs($this->owner)->get(route('pro.trial.index'))->assertSee('Profil à vérifier')->assertDontSee('data-play',false);
        $this->owner = User::factory()->completeForVerification()->create(['account_type'=>'professionnel', 'siret'=>'55210055400013',
            'is_active'=>true,'email_verified_at'=>now()]);
        $this->admin('invite')->assertSessionHas('success');
        $this->travel(14)->days();
        $this->actingAs($this->owner)->post(route('pro.trial.decide'), ['action'=>'accept', 'confirm'=>'on',
            'revision'=>PilotTrial::find($this->owner)->revision])->assertSessionHas('error');
        Http::assertNothingSent();
    }

    public function test_future_flags_still_require_scopes_consent_admission_and_budget_in_isolated_test(): void
    {
        $this->join();
        $this->admin('plan', ['limit_cents'=>201,'permissions'=>['connect','send','receive']])->assertSessionHas('success');
        PartnerOnboarding::apply($this->owner,false,'both');
        $decision = ['confirm'=>'on','siret'=>$this->owner->siret,'previous'=>PartnerOnboarding::current($this->owner)->application_ref];
        $this->adminAdmission('select', $decision);
        $this->assertFalse(PartnerAccess::enabled($this->owner));
        foreach (['trial_network','send','receive','reply','report'] as $scope) {
            config(['einvoicing.partner.'.$scope=>true]);
        }
        $this->assertTrue(PartnerAccess::enabled($this->owner));
        $link = $this->connection();
        $this->adminAdmission('prepare', ['connection'=>$link->id,'previous'=>DB::table('einvoice_admissions')->value('version')] + $decision);
        $this->assertFalse(PartnerGrants::allows($this->owner,$link,'send'));
        foreach (['draft','activate'] as $action) {
            app(PartnerGrants::class)->decide($this->admin,$this->owner,[
                'action'=>$action,'siren'=>$this->siren,'connection'=>$link->id,'directions'=>['send','receive'],
                'confirm'=>1,'previous'=>PartnerGrants::latest($link)?->id ?? 0,
            ]);
        }
        foreach (['send'=>true,'receive'=>true,'reply'=>false,'report'=>false] as $op=>$allowed) {
            $this->assertSame($allowed,PartnerGrants::allows($this->owner,$link,$op));
        }
        PilotTrial::reserve($this->owner,'connect','try1');
        PilotTrial::reserve($this->owner,'receive','123');
        PilotTrial::reserve($this->owner,'receive','123');
        try {
            PilotTrial::reserve($this->owner,'send','124');
            $this->fail('Budget dépassé');
        } catch (DomainException $e) {
            $this->assertStringContainsString('Plafond',$e->getMessage());
        }
        $this->assertSame(201,PilotTrial::find($this->owner)->reserved_cents);
        $this->admin('pause')->assertSessionHas('success');
        $this->assertSame('close', PartnerGrants::latest($link)->action);
        $this->assertFalse(PartnerGrants::allows($this->owner,$link,'send'));
        Http::assertNothingSent();
    }

    public function test_group_limit_blocks_even_the_first_reservation_and_a_decline_costs_nothing(): void
    {
        $trial = $this->join();
        $this->admin('plan', ['limit_cents'=>500, 'permissions'=>['connect']])->assertSessionHas('success');
        config(['einvoicing.partner.trial_network'=>true]);
        DB::table('einvoice_trial_budget')->update(['month'=>now('Europe/Paris')->format('Y-m'), 'reserved_cents'=>999]);
        try {
            PilotTrial::reserve($this->owner, 'connect', 'unpaid');
            $this->fail('Plafond collectif ignoré');
        } catch (DomainException $e) {
            $this->assertStringContainsString('Plafond', $e->getMessage());
        }
        $this->assertSame(0, PilotTrial::find($this->owner)->reserved_cents);
        $this->actingAs($this->owner)->post(route('pro.trial.decide'), ['action'=>'leave', 'confirm'=>'on',
            'revision'=>PilotTrial::find($this->owner)->revision])->assertSessionHas('success');
        $this->assertFalse(PilotTrial::permits($this->owner, 'connect'));
        $this->owner = User::factory()->completeForVerification()->create(['account_type'=>'professionnel','siret'=>'73282932000074',
            'is_active'=>true,'email_verified_at'=>now()]);
        $this->admin('invite')->assertSessionHas('success');
        $this->actingAs($this->owner)->post(route('pro.trial.decide'), ['action'=>'decline',
            'revision'=>PilotTrial::find($this->owner)->revision])->assertSessionHas('success');
        $this->assertSame('available', DocumentAccess::for($this->owner)['state']);
        $this->assertNull(PilotTrial::find($this->owner)->accepted_at);
        Http::assertNothingSent();
    }

    private function adminAdmission(string $action, array $data): void
    {
        $this->actingAs($this->admin)->post(route('admin.einvoices.admission',$this->owner),['action'=>$action] + $data)
            ->assertSessionHas('success');
    }
}
