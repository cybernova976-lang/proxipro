<?php

namespace Tests\Feature\Pro;

use App\Models\ElectronicDocument as Document;
use App\Models\ProInvoice;
use App\Models\PublisherWorkspace;
use App\Models\SuperPdpConnection as Link;
use App\Models\User;
use App\Services\EInvoicing\Archive;
use App\Services\EInvoicing\Example;
use App\Services\EInvoicing\PartnerAccess;
use App\Services\EInvoicing\PartnerApi;
use App\Services\EInvoicing\PartnerSync;
use App\Services\EInvoicing\PilotExchangeCheck;
use App\Services\EInvoicing\PilotRollout;
use App\Services\EInvoicing\ProductionCheck;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class SuperPdpPartnerTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private array $company;

    private array $sessionStatus = ['client_id' => 'partner', 'company_verification_status' => 'verified',
        'user_identity_verification_status' => 'verified'];

    private array $buyerAddresses = ['0225:999999980', '0225:999999980_LYON'];

    private bool $valid = true;

    private int $revokeStatus = 200;

    private array $uploads = [];

    private bool $lost = false;

    private bool $wrongReceipt = false;

    private bool $rotateFails = false;

    private bool $remoteRevoked = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = $this->professional(Example::invoice('sale')->seller_snapshot['siret']);
        $this->actingAs($this->owner);
        config(['einvoicing.partner' => ['client_id' => 'partner', 'secret' => 'fake-secret',
            'pilot_ids' => [(string) $this->owner->id], 'send' => true]]);
        $this->company = ['id' => 51, 'env' => 'production', 'number' => '999999998',
            'number_scheme' => 'fr_siren', 'formal_name' => 'Atelier Test'];
        Http::preventStrayRequests();
        Http::fake([PartnerApi::HOST.'/*' => function (Request $request) {
            $path = parse_url($request->url(), PHP_URL_PATH);
            if ($path === '/oauth2/token') {
                $refresh = $request['grant_type'] === 'refresh_token';
                if ($refresh && $this->rotateFails) {
                    return Http::response(['error' => 'invalid_grant'], 400);
                }
                $key = $refresh ? 'second' : 'first';

                return Http::response(['access_token' => 'access-'.$key, 'refresh_token' => 'refresh-'.$key, 'expires_in' => 1800]);
            }
            if ($path === '/oauth2/revoke') {
                return Http::response('', $this->revokeStatus);
            }
            if ($path === '/v1.beta/invoices' && $request->method() === 'POST') {
                parse_str(parse_url($request->url(), PHP_URL_QUERY), $params);
                $row = ['id' => 451, 'external_id' => $params['external_id'], 'company_id' => 51, 'direction' => 'out'];
                $this->uploads[] = $row;
                if ($this->lost) {
                    return Http::response('', 504);
                }

                return Http::response($this->wrongReceipt ? ['company_id' => 99] + $row : $row);
            }

            if ($path === '/v1.beta/oauth2_sessions/me' && $this->remoteRevoked) {
                return Http::response([], 401);
            }

            return Http::response(match ($path) {
                '/v1.beta/oauth2_sessions/me' => $this->sessionStatus,
                '/v1.beta/companies/me' => $this->company,
                '/v1.beta/directory_entries' => ['data' => [
                    ['company' => $this->company, 'directory' => 'ppf', 'identifier' => $this->company['number'], 'status' => 'created'],
                    ['company' => $this->company, 'directory' => 'ppf', 'identifier' => $this->company['number'].'_SUD', 'status' => 'created', 'effective_date' => today()->addWeek()->toDateString()],
                    ['company' => $this->company, 'directory' => 'peppol', 'identifier' => '0225:999999998_OLD', 'status' => 'created'],
                ]],
                '/v1.beta/french_directory/entries' => ['data' => $this->directory($request['number'])],
                '/v1.beta/validation_reports' => ['data' => [['is_valid' => $this->valid]]],
                '/v1.beta/invoices' => ['data' => $this->uploads, 'has_before' => false],
                default => throw new \LogicException('Unexpected '.$path),
            });
        }]);
    }

    private function professional(string $siret): User
    {
        return User::factory()->completeForVerification()->create(['account_type' => 'professionnel', 'is_active' => true,
            'siret' => $siret, 'company_name' => 'Entreprise Test', 'identity_verified' => true]);
    }

    private function directory(string $siren): array
    {
        $base = ['company' => ['number' => $siren, 'formal_name' => 'Entreprise fictive'], 'is_active' => true];
        $ids = $siren === '999999980' ? $this->buyerAddresses : ['0225:'.$siren];

        return array_merge(array_map(fn ($id) => ['identifier' => $id] + $base, $ids), [
            ['identifier' => '0225:'.$siren.'_OLD', 'is_active' => false] + $base,
            ['identifier' => '0225:'.$siren.'_TECH', 'is_replyto' => true] + $base,
            ['identifier' => '0225:'.$siren.'_BAD', 'company' => ['number' => '000000000']] + $base,
            ['identifier' => '0225:123456789'] + $base,
        ]);
    }

    private function url(string $action, mixed $id = []): string
    {
        return route('pro.einvoices.partner.'.$action, $id);
    }

    private function start(bool $receive = false): array
    {
        $result = $this->post($this->url('start'), ['consent' => 'on', 'reception' => (int) $receive]);
        $result->assertRedirect()->assertSessionMissing('error');
        $url = $result->headers->get('location');
        $this->assertStringStartsWith(PartnerApi::HOST.'/oauth2/authorize?', $url);
        $this->assertStringNotContainsString('fake-secret', $url);
        parse_str(parse_url($url, PHP_URL_QUERY), $params);

        return $params;
    }

    private function returnFromPartner(string $state)
    {
        $response = $this->get($this->url('callback', ['state' => $state, 'code' => 'dummy-code']));
        $user = auth()->user();
        $link = PartnerAccess::link($user);
        if ($link?->verified() && ! PartnerAccess::verificationOnly($user)
            && ! DB::table('einvoice_grants')->where('connection_id', $link->id)->exists()) {
            ApprovedPilot::seed($link);
        }

        return $response;
    }

    private function connect(): Link
    {
        $this->returnFromPartner($this->start()['state'])->assertRedirectToRoute('pro.einvoices.partner.index')->assertSessionHas('success');

        return Link::where('user_id', auth()->id())->firstOrFail();
    }

    private function invoice(): ProInvoice
    {
        $invoice = Example::invoice('sale');
        $invoice->client_email = 'client@example.test';
        $invoice->user_id = $this->owner->id;
        $invoice->save();

        return $invoice->fresh();
    }

    private function issued(): Document
    {
        return app(Archive::class)->member($this->owner, $this->invoice()->id, 'france', false, '0225:999999980');
    }

    private function review(Document $doc): array
    {
        $this->post($this->url('review', $doc))->assertSessionHas('partner_review')->assertSessionMissing('error');

        return ['nonce' => session('partner_review.nonce'), 'confirm' => 'on'];
    }

    private function decision(User $admin, object $row, string $decision = 'approved'): void
    {
        $this->actingAs($admin)->post(route('admin.einvoices.decide', $row->id), [
            'decision' => $decision, 'siren' => $row->siren, 'confirm' => 'on', 'fingerprint' => $row->fingerprint,
        ])->assertSessionHas('success')->assertSessionMissing('error');
        $this->actingAs($this->owner);
    }

    public function test_controlled_secondary_admin_is_denied_and_an_uncertain_deposit_never_reuses_approval(): void
    {
        $this->connect();
        $doc = $this->issued();
        $review = $this->review($doc);
        config(['einvoicing.controlled' => true]);
        $this->post($this->url('send', $doc), $review);
        $row = DB::table('einvoice_approvals')->first();
        $delegate = User::factory()->delegatedAdmin('view_statistics')->create(['is_active' => true]);
        $this->actingAs($delegate)->get(route('admin.einvoices.approvals'))->assertForbidden();
        $this->post(route('admin.einvoices.decide', $row->id), [
            'decision' => 'approved', 'siren' => $row->siren, 'confirm' => 'on', 'fingerprint' => $row->fingerprint,
        ])->assertForbidden();
        $this->post(route('admin.einvoices.trust', $this->owner), ['mode' => 'trusted'])->assertForbidden();
        $this->assertDatabaseCount('einvoice_trust_events', 0);
        $admin = User::factory()->principalAdmin()->create(['is_active' => true]);
        $this->decision($admin, $row);
        $this->lost = true;
        $this->post($this->url('send', $doc), $review)->assertSessionHas('error');
        $this->assertDatabaseHas('einvoice_approvals', ['action' => 'send', 'state' => 'failed']);
        $this->post($this->url('send', $doc), $review)->assertSessionHas('error');
        $this->assertCount(1, $this->uploads);
        $this->assertSame('uncertain', $doc->fresh()->state);
    }

    public function test_controlled_connection_and_deposit_require_separate_explicit_single_use_approvals(): void
    {
        config(['einvoicing.controlled' => true]);
        $admin = User::factory()->principalAdmin()->create(['is_active' => true]);
        $queue = route('admin.einvoices.approvals');
        for ($i = 0; $i < 2; $i++) {
            $this->post($this->url('start'), ['consent' => 'on'])->assertRedirectToRoute('pro.einvoices.partner.index');
        }
        $this->assertDatabaseCount('einvoice_approvals', 1);
        $row = DB::table('einvoice_approvals')->first();
        $this->assertSame(200, $row->estimated_cents);
        $this->assertSame(1, $admin->notifications()->count());
        $this->get($this->url('index'))->assertOk()->assertSee('Mes demandes de validation');
        $this->actingAs($admin)->get($queue)->assertOk()->assertSee('Raccordement')->assertSee('2,00 € HT')
            ->assertDontSee('fake-secret')->assertDontSee('first-refresh');
        $this->post(route('admin.einvoices.decide', $row->id), [
            'decision' => 'approved', 'siren' => '123456789', 'confirm' => 'on', 'fingerprint' => $row->fingerprint,
        ])->assertSessionHas('error');
        $this->decision($admin, $row);
        Http::assertNothingSent();
        $this->connect();
        $this->assertDatabaseHas('einvoice_approvals', ['action' => 'connect', 'state' => 'done']);
        $doc = $this->issued();
        $this->post($this->url('review', $doc))->assertSessionMissing('partner_review');
        $this->decision($admin, DB::table('einvoice_approvals')->where('action', 'review')->first());
        $review = $this->review($doc);
        $url = $this->url('send', $doc);
        $this->post($url, $review)->assertSessionHas('partner_review');
        $send = DB::table('einvoice_approvals')->where('action', 'send')->first();
        $this->assertStringNotContainsString('0225:', $send->summary);
        $this->actingAs($admin)->get($queue)->assertOk()->assertSee('0225:999999980')->assertSee('0,01 € HT');
        $this->decision($admin, $send);
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'validation_reports'));
        $this->assertCount(0, $this->uploads);
        $this->actingAs($this->owner)->get(route('pro.einvoices.show', $doc))->assertOk()->assertSee('Validation préalable.');
        $this->post($url, $review)->assertSessionHas('success')->assertSessionMissing('error');
        $this->post($url, $review)->assertSessionHas('error');
        $this->assertCount(1, $this->uploads);
        $this->assertDatabaseHas('einvoice_approvals', ['id' => $send->id, 'state' => 'done']);
        $this->actingAs($admin)->get($queue.'?history=1')->assertOk()->assertSee('Action exécutée');
    }

    public function test_controlled_expired_withdrawn_or_refused_approval_cannot_authorize_a_transmission(): void
    {
        config(['einvoicing.controlled' => true]);
        $admin = User::factory()->principalAdmin()->create(['is_active' => true]);
        $url = $this->url('start');
        $this->post($url, ['consent' => 'on']);
        $table = DB::table('einvoice_approvals');
        $first = $table->first();
        $this->decision($admin, $first, 'denied');
        $this->post($url, ['consent' => 'on'])->assertRedirectToRoute('pro.einvoices.partner.index');
        $next = $table->latest('id')->first();
        $this->decision($admin, $next);
        $this->decision($admin, $next, 'withdrawn');
        $this->post($url, ['consent' => 'on'])->assertRedirectToRoute('pro.einvoices.partner.index');
        $this->decision($admin, $table->first());
        $this->travel(61)->minutes();
        $this->post($url, ['consent' => 'on'])->assertRedirectToRoute('pro.einvoices.partner.index');
        $this->assertDatabaseCount('einvoice_approvals', 4);
        Http::assertNothingSent();
    }

    public function test_monthly_autonomy_limit_queues_new_deposits_and_keeps_the_first_receipt(): void
    {
        $link = $this->connect();
        $doc = $this->issued();
        config(['einvoicing.controlled' => true]);
        $admin = User::factory()->principalAdmin()->create(['is_active' => true]);
        $grant = DB::table('einvoice_grants')->value('id');
        DB::table('einvoice_grants')->update(['actor_id' => $admin->id, 'scope_siret' => $this->owner->siret, 'monthly_limit' => 1]);
        $this->actingAs($admin)->post(route('admin.einvoices.trust', $this->owner), [
            'mode' => 'trusted', 'grant' => $grant, 'previous' => 0, 'confirm' => 'on', 'siren' => $link->siren, 'daily_limit' => 10,
        ])->assertSessionHas('success');
        $this->actingAs($this->owner);
        $this->post($this->url('send', $doc), $this->review($doc))->assertSessionMissing('error');
        $this->assertCount(1, $this->uploads);
        $this->assertTrue(\App\Services\EInvoicing\RecurringExchange::reserve($this->owner, $link, 'send', (string) $doc->id));
        $this->assertDatabaseCount('einvoice_auto_usage', 1);
        try {
            \App\Services\EInvoicing\OperationApproval::execute($this->owner, $link, ['send', ['Dossier' => $doc->id + 1]], fn () => $this->fail());
            $this->fail();
        } catch (\App\Services\EInvoicing\ApprovalRequired) {
            $this->assertDatabaseHas('einvoice_approvals', ['action' => 'send', 'state' => 'pending', 'trust_id' => null]);
            $this->assertDatabaseHas('einvoice_alerts', ['event' => 'cost', 'channel' => 'bell']);
        }
        $this->assertCount(1, $this->uploads);
    }

    public function test_daily_threshold_requires_manual_approval_without_changing_trust_or_making_a_second_upload(): void
    {
        $link = $this->connect();
        $doc = $this->issued();
        config(['einvoicing.controlled' => true]);
        $admin = User::factory()->principalAdmin()->create(['is_active' => true]);
        $rule = ['mode' => 'trusted', 'grant' => DB::table('einvoice_grants')->value('id'), 'previous' => 0,
            'confirm' => 'on', 'siren' => $link->siren, 'daily_limit' => 1];
        $url = route('admin.einvoices.trust', $this->owner);
        $this->actingAs($admin)->post($url, ['daily_limit' => 0] + $rule)->assertSessionHasErrors('daily_limit');
        $this->post($url, $rule)->assertSessionHas('success');
        $this->actingAs($this->owner);
        $this->post($this->url('send', $doc), $this->review($doc))->assertSessionMissing('error');
        $this->assertCount(1, $this->uploads);
        $this->assertDatabaseHas('einvoice_alerts', ['event' => 'limit', 'channel' => 'bell', 'status' => 'sent']);
        $this->assertDatabaseHas('einvoice_alerts', ['event' => 'direct', 'channel' => 'bell', 'status' => 'sent']);
        $this->assertSame(1, \App\Services\EInvoicing\InvoiceTrust::used($link->siren));
        try {
            \App\Services\EInvoicing\OperationApproval::execute($this->owner, $link, ['send', ['Référence' => 'TEST2']], fn () => $this->fail());
            $this->fail();
        } catch (\App\Services\EInvoicing\ApprovalRequired) {
            $this->assertDatabaseHas('einvoice_approvals', ['action' => 'send', 'state' => 'pending', 'trust_id' => null]);
        }
        $this->actingAs($admin)->post($url, ['daily_limit' => 2, 'previous' => DB::table('einvoice_trust_events')->value('id')] + $rule)
            ->assertSessionHas('success');
        $this->assertDatabaseHas('einvoice_approvals', ['action' => 'send', 'state' => 'withdrawn']);
        $this->assertSame(1, \App\Services\EInvoicing\InvoiceTrust::used($link->siren));
        $this->travelTo(now('Europe/Paris')->addDay()->startOfDay()->addMinute()->timezone(config('app.timezone')));
        $this->assertSame(0, \App\Services\EInvoicing\InvoiceTrust::used($link->siren));
    }

    public function test_trusted_sender_is_bound_to_one_grant_does_not_send_pending_work_or_exempt_other_actions(): void
    {
        $link = $this->connect();
        $doc = $this->issued();
        config(['einvoicing.controlled' => true]);
        $admin = User::factory()->principalAdmin()->create(['is_active' => true]);
        $url = route('admin.einvoices.trust', $this->owner);
        $grant = DB::table('einvoice_grants')->first();
        $this->post($this->url('review', $doc));
        $this->actingAs($admin)->get(route('admin.einvoices'))->assertOk()->assertSee('Déclarer cette entreprise de confiance');
        $data = ['mode' => 'trusted', 'grant' => $grant->id, 'previous' => 0, 'confirm' => 'on', 'siren' => $link->siren];
        $this->post($url, ['siren' => '000000000'] + $data)->assertSessionHas('error');
        $this->post($url, $data)->assertSessionHas('success');
        $this->post($url, $data)->assertSessionHas('error');
        $this->assertDatabaseHas('einvoice_approvals', ['action' => 'review', 'state' => 'withdrawn']);
        $this->assertCount(0, $this->uploads);
        $this->get(route('admin.einvoices'))->assertOk()->assertSee('Rétablir ma validation à chaque envoi');
        $this->actingAs($this->owner)->post($this->url('check'));
        $this->assertDatabaseHas('einvoice_approvals', ['action' => 'inspect', 'state' => 'pending']);
        foreach (['report', 'reply', 'sync', 'connect', 'revoke'] as $action) {
            $this->assertNull(\App\Services\EInvoicing\InvoiceTrust::active($this->owner, $link, $action));
        }
        $review = $this->review($doc);
        $this->get(route('pro.einvoices.show', $doc))->assertOk()->assertSee('Envoi direct.');
        $this->post($this->url('send', $doc), $review)->assertSessionMissing('error');
        $this->assertCount(1, $this->uploads);
        $event = DB::table('einvoice_trust_events')->first();
        $this->assertDatabaseHas('einvoice_approvals', ['action' => 'send', 'state' => 'done', 'trust_id' => $event->id]);
        $this->actingAs($admin)->post($url, ['mode' => 'manual', 'grant' => $grant->id, 'previous' => $event->id])->assertSessionHas('success');
        $this->assertNull(\App\Services\EInvoicing\InvoiceTrust::active($this->owner, $link, 'send'));
        $this->post($url, ['previous' => DB::table('einvoice_trust_events')->max('id')] + $data)->assertSessionHas('success');
        ApprovedPilot::seed($link);
        $this->assertNull(\App\Services\EInvoicing\InvoiceTrust::active($this->owner, $link, 'send'));
        $this->assertDatabaseCount('einvoice_trust_events', 3);
    }

    public function test_even_an_explicitly_selected_account_must_stay_active_and_email_verified(): void
    {
        $link = $this->connect();
        $owner = $this->owner;
        $this->assertTrue(PartnerAccess::verified($owner, $link));
        $calls = Http::recorded()->count();
        foreach ([['is_active' => false], ['is_active' => true, 'email_verified_at' => null]] as $change) {
            $owner->forceFill($change)->save();
            $this->assertFalse(PartnerAccess::enabled($owner));
            $this->assertFalse(PartnerAccess::verified($owner, $link));
            $this->assertFalse(\App\Services\EInvoicing\PartnerGrants::allows($owner, $link, 'send'));
        }
        Http::assertSentCount($calls);
    }

    public function test_journey_only_offers_preparation_for_a_verified_and_enabled_account_with_write_access(): void
    {
        $guide = route('tools.e-invoicing');
        $this->get($guide)->assertOk()->assertSee('Vérifier mon entreprise')->assertDontSee('Préparer mon envoi');
        $this->get(route('pro.einvoices.index'))->assertOk()->assertSee('id="parcours-facture"', false)
            ->assertSee(route('pro.invoices.create'))->assertDontSee(route('pro.einvoices.simulator'))
            ->assertDontSee('tab=demo');
        $this->get(route('pro.einvoices.index', ['tab' => 'demo']))->assertOk()->assertDontSee('id="parcours-facture"', false);
        Http::assertNothingSent();
        $this->connect();
        foreach ([$guide, route('pro.invoices.create'), route('tools.create-invoice')] as $entry) {
            $this->get($entry)->assertOk()->assertSee('Préparer mon envoi')
                ->assertSee('href="'.route('pro.einvoices.index').'"', false)
                ->assertDontSee('En attendant l’activation')->assertDontSee('Envoyer la facture électronique');
        }
        config(['einvoicing.partner.send' => false]);
        $this->get($guide)->assertSee('En attendant l’activation')->assertDontSee('Préparer mon envoi');
        config(['einvoicing.partner.send' => true, 'einvoicing.partner.pilot_ids' => []]);
        $this->get($guide)->assertSee('entreprises pilotes')->assertDontSee('Préparer mon envoi');
        config(['einvoicing.partner.pilot_ids' => [(string) $this->owner->id]]);
        $this->assertDatabaseCount('document_trials', 0);
        $this->owner->proSubscriptions()->update(['status' => 'expired']);
        DB::table('document_trials')->insert(['user_id' => $this->owner->id, 'started_at' => now()->subDays(10)]);
        $this->get($guide)->assertSee('lecture seule')->assertDontSee('Préparer mon envoi');
        $this->assertSame([], $this->uploads);
        $this->assertDatabaseCount('electronic_documents', 0);
    }

    public function test_company_guide_distinguishes_a_missing_siret_authorization_and_closed_delivery(): void
    {
        $url = $this->url('index');
        $siret = $this->owner->siret;
        $this->owner->update(['siret' => null]);
        $this->get($url)->assertOk()->assertSee('Renseigner mon SIRET')->assertSee('Activation')->assertDontSee(route('pro.einvoices.simulator'))
            ->assertDontSee('Continuer sur SUPER PDP')->assertDontSee('Envoi disponible');
        $this->owner->update(['siret' => $siret]);
        $this->get($url)->assertOk()->assertSee('Continuer sur SUPER PDP')
            ->assertSee('name="consent" required', false)->assertSee('Envoi réel fermé');
        Http::assertNothingSent();
        $this->returnFromPartner($this->start(true)['state'])->assertSessionHas('success');
        $this->get($url)->assertOk()->assertSee('Envoi disponible')->assertSee('Choisissez la facture à envoyer')
            ->assertDontSee('Continuer sur SUPER PDP')->assertSee('La relève des originaux dans Prokejem reste fermée.');
        config(['einvoicing.partner.send' => false, 'einvoicing.partner.receive' => true]);
        $this->get($url)->assertOk()->assertSee('Recevez vos factures fournisseurs')->assertSee('Envoi réel fermé')
            ->assertSee('Accéder aux factures fournisseurs')->assertDontSee('Choisissez la facture à envoyer');
        config(['einvoicing.partner.client_id' => 'different']);
        $this->get($url)->assertOk()->assertSee('Connexion à vérifier')->assertDontSee('Adresse active')
            ->assertDontSee('Actualiser les vérifications')->assertSee('Révoquer l’accès');
        $this->assertDatabaseCount('document_trials', 0);
        $this->assertSame([], $this->uploads);
    }

    public function test_only_principal_can_pause_selected_pilot_and_resume_never_restarts_sync_or_opens_delivery(): void
    {
        $link = $this->connect();
        $link->update(['auto_sync' => true]);
        $doc = $this->issued();
        $review = $this->review($doc);
        $url = route('admin.einvoices.pilot', $this->owner->id);
        $pause = ['decision' => 'pause', 'previous' => 0, 'confirm' => 'on'];
        $other = User::factory()->delegatedAdmin()->create();
        $this->actingAs($other)->post($url, $pause)->assertForbidden();
        $admin = User::factory()->principalAdmin()->create();
        $this->actingAs($admin)->get(route('admin.einvoices'))->assertOk()->assertSee('Suspendre l’accès du compte');
        $this->post(route('admin.einvoices.pilot', $other->id), $pause)->assertNotFound();
        $this->post($url, ['confirm' => 'no'] + $pause)->assertSessionHasErrors('confirm');
        $this->assertDatabaseCount('einvoice_pilot_decisions', 0);
        $this->post($url, $pause)->assertSessionHas('success');
        $this->assertFalse($link->fresh()->auto_sync);
        $this->post($url, $pause)->assertSessionHas('error');
        $this->get(route('admin.einvoices'))->assertSee('Lever la suspension');
        $this->actingAs($this->owner)->post($this->url('send', $doc), $review)->assertSessionHas('error');
        $this->assertSame([], $this->uploads);
        $this->get($this->url('index'))->assertSee('Accès suspendu')->assertSee('Révoquer l’accès');
        config(['einvoicing.partner.send' => false]);
        $this->actingAs($admin)->post($url, ['decision' => 'resume', 'previous' => DB::table('einvoice_pilot_decisions')->value('id')] + $pause)
            ->assertSessionHas('success');
        $this->post($url, $pause)->assertSessionHas('error');
        $this->assertDatabaseCount('einvoice_pilot_decisions', 2);
        $this->assertFalse($link->fresh()->auto_sync);
        $this->actingAs($this->owner)->get($this->url('index'))->assertSee('Envoi réel fermé')->assertDontSee('Accès suspendu');
    }

    public function test_private_rollout_consent_state_and_account_are_required(): void
    {
        $this->post($this->url('start'))->assertSessionHasErrors('consent');
        $params = $this->start();
        $this->assertSame('send', $params['superpdp_send_and_receive']);
        $this->assertSame('999999998', $params['superpdp_company_number']);
        $this->returnFromPartner('wrong')->assertSessionHas('error');
        $this->returnFromPartner($params['state'])->assertSessionHas('error');
        $params = $this->start();
        $this->travel(16)->minutes();
        $this->returnFromPartner($params['state'])->assertSessionHas('error');
        $params = $this->start();
        $this->actingAs($this->professional('73282932000074'));
        $this->returnFromPartner($params['state'])->assertSessionHas('error');
        $this->post($this->url('start'), ['consent' => 'yes'])->assertSessionHas('error');
        $this->get($this->url('index'))->assertOk()->assertSee('entreprises pilotes')->assertDontSee('Continuer sur SUPER PDP');
        Http::assertNothingSent();
    }

    public function test_authorization_and_reception_are_bound_to_the_verified_company_and_refresh_rotates_credentials(): void
    {
        $params = $this->start(true);
        $this->assertSame('any', $params['superpdp_send_and_receive']);
        $this->returnFromPartner($params['state'])->assertSessionHas('success')->assertHeader('Referrer-Policy', 'no-referrer');
        $this->returnFromPartner($params['state'])->assertSessionHas('error');
        $link = Link::sole();
        $this->assertTrue($link->verified());
        $this->assertSame(['0225:999999998' => 'active', '0225:999999998_SUD' => 'pending'], $link->addresses);
        $this->assertStringNotContainsString('refresh-first', $link->getRawOriginal('tokens'));
        $this->assertStringNotContainsString('access-first', $link->toJson());
        Http::assertSent(fn ($r) => ($r['grant_type'] ?? null) === 'authorization_code' && $r['client_secret'] === 'fake-secret'
            && $r['redirect_uri'] === $params['redirect_uri']
            && rtrim(strtr(base64_encode(hash('sha256', $r['code_verifier'], true)), '+/', '-_'), '=') === $params['code_challenge']);
        $this->get($this->url('index'))->assertOk()->assertSee('Adresse active')->assertDontSee('access-first');
        $link->update(['expires_at' => now()->subMinute()]);
        $this->post($this->url('check'))->assertSessionHas('success');
        $this->assertSame('refresh-second', $link->fresh()->tokens['refresh']);
        Http::assertSent(fn ($r) => ($r['grant_type'] ?? null) === 'refresh_token' && $r['refresh_token'] === 'refresh-first');
        Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'Bearer access-second'));
        $this->post($this->url('disconnect'), ['confirm' => 1])->assertSessionHas('success');
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/oauth2/revoke') && $r['token'] === 'refresh-second');
        $this->assertDatabaseCount('super_pdp_connections', 0);
    }

    public function test_verifications_are_rechecked_and_block_any_business_request_until_both_pass(): void
    {
        $this->sessionStatus['company_verification_status'] = 'needs_review';
        $link = $this->connect();
        $this->assertFalse($link->verified());
        $this->get($this->url('index'))->assertOk()->assertSee('En cours d’examen');
        $this->sessionStatus['company_verification_status'] = 'verified';
        unset($this->sessionStatus['user_identity_verification_status']);
        $this->post($this->url('review', $this->issued()))->assertSessionHas('error');
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'companies/me') || str_contains($r->url(), 'directory'));
        $this->sessionStatus['user_identity_verification_status'] = 'verified';
        $this->post($this->url('check'))->assertSessionHas('success');
        $this->assertTrue($link->fresh()->verified());
        $this->sessionStatus['user_identity_verification_status'] = 'failed';
        $this->post($this->url('check'))->assertSessionHas('success');
        $this->assertFalse($link->fresh()->verified());
        $this->get($this->url('index'))->assertSee('Refusée');
    }

    public function test_sandbox_or_changed_provider_id_cannot_be_used_with_member_invoices(): void
    {
        $this->company['env'] = 'sandbox';
        $this->returnFromPartner($this->start()['state'])->assertSessionHas('error');
        $this->assertNotNull(Link::sole()->disabled_at);
        $this->post($this->url('disconnect'), ['confirm' => 1]);
        $this->company['env'] = 'production';
        $link = $this->connect();
        $this->company['id']++;
        $this->post($this->url('review', $this->issued()))->assertSessionHas('error');
        $this->assertFalse($link->fresh()->verified());
        $this->assertSame([], $this->uploads);
    }

    public function test_two_companies_can_connect_without_cross_access_or_duplicate_registration(): void
    {
        $this->connect();
        $doc = $this->issued();
        $second = $this->professional('73282932000074');
        $third = $this->professional('73282932000074');
        config(['einvoicing.partner.pilot_ids' => array_map('strval', [$this->owner->id, $second->id, $third->id])]);
        $this->actingAs($second);
        $this->company['number'] = '732829320';
        $this->company['id'] = 77;
        $this->assertTrue($this->connect()->verified());
        foreach (['review', 'send', 'reconcile', 'reroute'] as $action) {
            $this->post($this->url($action, $doc))->assertNotFound();
        }
        $this->post($this->url('directory', $doc->pro_invoice_id))->assertNotFound();
        $this->actingAs($third);
        $this->returnFromPartner($this->start()['state'])->assertSessionHas('error');
        $this->assertSame(2, Link::whereNotNull('verified_siren')->count());
        $this->assertSame([], $this->uploads);
    }

    public function test_only_verified_active_addresses_are_offered_and_stale_routing_can_be_replaced_before_sending(): void
    {
        $this->connect();
        $invoice = $this->invoice();
        $params = ['destination' => 'france', 'operation' => 'france'];
        $this->followingRedirects()->post($this->url('directory', $invoice), $params)->assertOk()
            ->assertSee('0225:999999980_LYON')->assertDontSee('_BAD')->assertDontSee('_TECH')->assertDontSee('_OLD');
        $this->get(route('pro.einvoices.prepare', ['id' => $invoice->id] + $params))->assertSee('0225:999999980_LYON');
        $this->post(route('pro.einvoices.generate', $invoice), $params + ['address' => '0225:999999980']);
        $doc = Document::sole();
        $data = $this->review($doc);
        $this->buyerAddresses = ['0225:999999980_LYON'];
        $this->post($this->url('send', $doc), $data)->assertSessionHas('error');
        $this->assertSame([], $this->uploads);
        $this->post($this->url('reroute', $doc), ['address' => '0225:999999980_LYON', 'confirm' => 'on'])->assertSessionHas('success');
        $this->assertSame('replaced', $doc->fresh()->state);
        $this->assertSame($doc->bytes(), $doc->fresh()->bytes());
        $this->assertStringContainsString('999999980_LYON', Document::where('state', 'prepared')->sole()->xml);
        $this->post($this->url('review', $doc))->assertSessionHas('error');
    }

    public function test_confirmed_upload_is_bound_to_the_original_and_never_duplicated(): void
    {
        $this->connect();
        $doc = $this->issued();
        $url = $this->url('send', $doc);
        $this->post($url, ['nonce' => str_repeat('a', 48), 'confirm' => 1])->assertSessionHas('error');
        $data = $this->review($doc);
        $this->get(route('pro.einvoices.show', $doc))->assertOk()->assertSee('Envoyer la facture électronique');
        $this->post($url, ['nonce' => $data['nonce']])->assertSessionHasErrors('confirm');
        $this->post($url, $data)->assertSessionHas('success');
        $this->post($url, $data)->assertSessionHas('error');
        $this->post($this->url('review', $doc))->assertSessionHas('error');
        $this->assertCount(1, $this->uploads);
        $this->assertSame(451, (int) $doc->fresh()->remote_id);
        $this->assertSame('api:uploaded', $doc->fresh()->state);
        Http::assertSent(fn ($r) => $r->url() === PartnerApi::HOST.'/v1.beta/invoices?processing_rule=B2B&external_id='.$doc->reference
            && $r->body() === $doc->bytes() && $r->hasHeader('Authorization', 'Bearer access-first'));
        $this->get(route('pro.einvoices.show', $doc))->assertDontSee('Envoyer la facture électronique');
    }

    public function test_private_connection_and_directory_checks_are_distinct_from_real_exchange_evidence(): void
    {
        config(['app.url' => 'https://prokejem.example', 'legal.siret' => $this->owner->siret,
            'legal.registration_number' => $this->company['number'], 'einvoicing.partner.pilot_ids' => ['publisher']]);
        $this->owner->forceFill(['email_verified_at' => now(), 'is_active' => true])->save();
        PublisherWorkspace::forceCreate(PublisherWorkspace::identity() + [
            'user_id' => $this->owner->id, 'activated_at' => now(), 'invited_email' => $this->owner->email,
        ]);
        app(ProductionCheck::class)->run();
        $link = $this->connect();
        $this->get($this->url('index'))->assertOk()->assertSeeInOrder([
            'Vérification terminée', 'Actualiser les vérifications', 'Gérer la connexion',
        ])->assertSee('Adresse active')->assertDontSee('Contrôler mes échanges');
        $link->update(['addresses' => null]);
        $this->get($this->url('index'))->assertOk()->assertDontSee('Vérification terminée')
            ->assertSee('Entreprise vérifiée, adresse à confirmer')->assertSee('Annuaire indisponible');
        $this->post($this->url('check'))->assertSessionHas('success');
        $this->get($this->url('index'))->assertSee('Vérification terminée')->assertSee('Adresse active');
        $this->actingAs(User::factory()->principalAdmin()->create());
        $url = route('admin.einvoices');
        $this->get($url)->assertOk()->assertSee('Raccordement vérifié')->assertSee('Dernière vérification de l’entreprise')
            ->assertSee('Aucun dépôt enregistré')->assertSee('Aucun original enregistré')
            ->assertDontSee('access-first')->assertDontSee('refresh-first')->assertDontSee('0225:999999998');
        $link->update(['addresses' => ['0225:999999998' => 'pending']]);
        $this->get($url)->assertDontSee('Raccordement vérifié')->assertSee('Vérifier la réception auprès de SUPER PDP');
        $link->update(['disabled_at' => now()]);
        $this->get($url)->assertDontSee('Raccordement vérifié')->assertSee('Non contrôlé')->assertDontSee('Aucun dépôt enregistré');
        Http::assertNotSent(fn ($r) => str_contains($r->url(), '/invoices') || str_contains($r->url(), '/invoice_events'));
        $this->assertDatabaseCount('electronic_documents', 0);
    }

    public function test_pilot_proof_requires_an_acknowledgement_for_the_exact_uploaded_invoice(): void
    {
        $link = $this->connect();
        $doc = $this->issued();
        $status = fn () => array_values(PilotExchangeCheck::progress($this->owner, PilotExchangeCheck::last($link)));
        $this->assertSame(['Aucun dépôt enregistré', 'Aucun original enregistré'], $status());
        $this->post($this->url('send', $doc), $this->review($doc))->assertSessionHas('success');
        $this->assertSame('Contrôle à effectuer', $status()[0]);
        $this->post($this->url('proofs'))->assertSessionHas('success');
        $this->assertSame('Dépôt confirmé, livraison à confirmer', $status()[0]);
        $this->assertTrue(PilotExchangeCheck::last($link)['sent']);
        $this->assertFalse(PilotExchangeCheck::last($link)['delivered']);
        $this->assertSame(1, PilotRollout::volume()['sent']);
        $event = ['id' => 994, 'invoice_id' => 451, 'status_code' => 'fr:203'];
        PartnerSync::record($doc->fresh(), $event);
        $this->post($this->url('proofs'))->assertSessionHas('success');
        $this->assertTrue(PilotExchangeCheck::last($link)['delivered']);
        $this->assertSame('Confirmé', $status()[0]);
        $this->assertSame('Aucun dépôt enregistré', array_values(PilotExchangeCheck::progress(User::factory()->create(), null))[0]);
        $doc->events()->where('token', 'partner-994')->first()->update(['proof' => ['invoice_id' => 997] + $event]);
        $this->post($this->url('proofs'))->assertSessionHas('error');
        $this->assertFalse(PilotExchangeCheck::last($link)['delivered']);
        $this->assertTrue(PilotExchangeCheck::last($link)['failed']);
        $this->assertSame('À vérifier', $status()[0]);
        $this->travel(25)->hours();
        $this->assertSame('Contrôle à effectuer', $status()[0]);
        $this->assertCount(1, $this->uploads);
    }

    public function test_verification_only_stays_closed_even_when_other_pilots_can_use_live_actions(): void
    {
        config(['einvoicing.partner.pilot_ids' => ['verify:'.$this->owner->id],
            'einvoicing.partner.receive' => true, 'einvoicing.partner.auto_sync' => true]);
        $this->post($this->url('start'), ['consent' => 'on', 'reception' => 1])->assertSessionHas('error');
        $link = $this->connect();
        $this->assertTrue(PartnerAccess::verified($this->owner, $link));
        $this->assertFalse(PartnerAccess::ready($this->owner, $link));
        $this->get($this->url('index'))->assertOk()->assertSee('Vérification terminée')->assertDontSee('Contrôler mes échanges');
        $this->get(route('pro.einvoices.index'))->assertOk()->assertSee('Entreprise vérifiée · vérification seule')
            ->assertSee('Voir mes autorisations')->assertDontSee('Envoi disponible');
        $this->get($this->url('index'))->assertSee('aria-current="step"', false)->assertSee('Activation');
        $this->get(route('tools.e-invoicing'))->assertSee('Votre entreprise est vérifiée. L’envoi reste à activer.')
            ->assertDontSee('Préparer mon envoi')->assertDontSee('Reliez votre espace Pro à SUPER PDP');
        $this->post($this->url('sync'))->assertSessionHas('error');
        $this->post($this->url('proofs'))->assertSessionHas('error');
        $this->post($this->url('review', $this->issued()))->assertSessionHas('error');
        Http::assertNotSent(fn ($r) => str_contains($r->url(), '/invoices') || str_contains($r->url(), '/invoice_events'));
        config(['einvoicing.partner.pilot_ids' => ['verify:'.$this->owner->id, (string) $this->owner->id]]);
        $this->assertFalse(PartnerAccess::ready($this->owner, $link));
    }

    public function test_disabled_delivery_expired_confirmation_and_changed_invoice_are_blocked(): void
    {
        $this->connect();
        $doc = $this->issued();
        $data = $this->review($doc);
        $url = $this->url('send', $doc);
        config(['einvoicing.partner.send' => false]);
        $this->post($url, $data)->assertSessionHas('error');
        config(['einvoicing.partner.send' => true]);
        $data = $this->review($doc);
        $this->travel(11)->minutes();
        $this->get(route('pro.einvoices.show', $doc))->assertOk()->assertSee('expiré après 10 minutes')
            ->assertDontSee('Envoyer la facture électronique')->assertSee('Vérifier le destinataire');
        $this->post($url, $data)->assertSessionHas('error');
        $data = $this->review($doc);
        ProInvoice::findOrFail($doc->pro_invoice_id)->update(['total' => 999]);
        $this->post($url, $data)->assertSessionHas('error');
        $this->assertSame('prepared', $doc->fresh()->state);
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'validation_reports'));
        $this->assertSame([], $this->uploads);
    }

    public function test_rejected_format_and_declined_authorization_prevent_submission(): void
    {
        $this->connect();
        $doc = $this->issued();
        $this->valid = false;
        $this->post($this->url('send', $doc), $this->review($doc))->assertSessionHas('error');
        $this->valid = true;
        $data = $this->review($doc);
        $this->sessionStatus['company_verification_status'] = 'failed';
        $this->post($this->url('send', $doc), $data)->assertSessionHas('error');
        $this->assertSame([], $this->uploads);
        $this->assertSame('prepared', $doc->fresh()->state);
    }

    public function test_connection_loss_leaves_a_trace_and_reconciliation_never_uploads_again(): void
    {
        $this->connect();
        $doc = $this->issued();
        $this->lost = true;
        $this->post($this->url('send', $doc), $this->review($doc))->assertSessionHas('error');
        $this->assertSame('uncertain', $doc->fresh()->state);
        $this->post($this->url('review', $doc))->assertSessionHas('error');
        $this->post($this->url('reconcile', $doc))->assertSessionHas('success');
        $this->assertSame(451, (int) $doc->fresh()->remote_id);
        $this->assertCount(1, $this->uploads);
        $this->assertTrue($doc->events()->where('code', 'uncertain')->exists());
    }

    public function test_foreign_receipt_cannot_confirm_a_deposit(): void
    {
        $this->connect();
        $doc = $this->issued();
        $this->wrongReceipt = true;
        $this->post($this->url('send', $doc), $this->review($doc))->assertSessionHas('error');
        $this->assertSame('uncertain', $doc->fresh()->state);
        $this->assertNull($doc->fresh()->remote_id);
    }

    public function test_read_only_can_revoke_and_failed_revocation_suspends_access(): void
    {
        $link = $this->connect();
        $this->owner->proSubscriptions()->update(['status' => 'expired']);
        DB::table('document_trials')->insert(['user_id' => $this->owner->id, 'started_at' => now()->subDays(8)]);
        $this->get($this->url('index'))->assertOk()->assertSee('Consultez vos documents')
            ->assertSee('Révoquer l’accès')->assertDontSee('Continuer sur SUPER PDP')->assertDontSee('Envoi disponible');
        $this->postJson($this->url('check'))->assertForbidden();
        $this->revokeStatus = 503;
        $this->post($this->url('disconnect'), ['confirm' => 'on'])->assertSessionHas('error');
        $this->assertFalse($link->fresh()->verified());
        $this->revokeStatus = 200;
        $this->post($this->url('disconnect'), ['confirm' => 'on'])->assertSessionHas('success');
        $this->assertDatabaseCount('super_pdp_connections', 0);
    }

    public function test_expired_refresh_prevents_access(): void
    {
        $link = $this->connect();
        $this->rotateFails = true;
        $link->update(['expires_at' => now()->subMinute()]);
        $this->post($this->url('check'))->assertSessionHas('error');
        $this->assertNotNull($link->fresh()->disabled_at);
    }

    public function test_revocation_at_the_provider_blocks_the_next_action_even_after_review(): void
    {
        $link = $this->connect();
        $doc = $this->issued();
        $data = $this->review($doc);
        $this->remoteRevoked = true;
        $this->post($this->url('send', $doc), $data)->assertSessionHas('error');
        $this->assertNotNull($link->fresh()->disabled_at);
        $this->assertSame([], $this->uploads);
        $this->get($this->url('index'))->assertDontSee('Envoi disponible');
    }

    public function test_ineligible_invoices_and_test_documents_never_reach_the_partner(): void
    {
        $this->connect();
        $invoice = $this->invoice();
        $params = ['destination' => 'france', 'operation' => 'france'];
        $url = $this->url('directory', $invoice);
        $this->post($url, $params + ['public' => 1])->assertSessionHasErrors('public');
        $this->post($url, ['destination' => 'other'] + $params)->assertSessionHas('error');
        $invoice->update(['client_type' => 'individual']);
        $this->post($url, $params)->assertSessionHas('error');
        $demo = app(Archive::class)->sample($this->owner, 'sale', [], null);
        $this->post($this->url('review', $demo))->assertNotFound();
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'number=999999980'));
        $this->assertSame([], $this->uploads);
    }

    public function test_changing_the_profile_or_linking_a_different_siren_cannot_authorize_sending(): void
    {
        $this->company['number'] = '732829320';
        $this->returnFromPartner($this->start()['state'])->assertSessionHas('error');
        $this->assertFalse(Link::sole()->verified());
        $this->post($this->url('disconnect'), ['confirm' => 'yes']);
        $this->company['number'] = '999999998';
        $this->connect();
        $doc = $this->issued();
        $review = $this->review($doc);
        $this->owner->update(['siret' => '73282932000074']);
        $this->post($this->url('send', $doc), $review)->assertSessionHas('error');
        $this->assertSame([], $this->uploads);
        $this->get($this->url('index'))->assertSee('Accès suspendu');
    }

    public function test_parallel_requests_cannot_rotate_or_upload_while_a_deposit_is_in_progress(): void
    {
        $this->connect();
        $doc = $this->issued();
        $review = $this->review($doc);
        $lock = \Illuminate\Support\Facades\Cache::store('database')->lock('superpdp:company:'.$this->owner->id, 180);
        $this->assertTrue($lock->get());
        try {
            $this->post($this->url('send', $doc), $review)->assertSessionHas('error');
            $this->post($this->url('check'))->assertSessionHas('error');
            $this->assertSame([], $this->uploads);
        } finally {
            $lock->release();
        }
    }
}
