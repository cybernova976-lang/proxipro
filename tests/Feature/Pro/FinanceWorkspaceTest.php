<?php

namespace Tests\Feature\Pro;

use App\Models\AccountantAccess;
use App\Models\AccountantQuestion;
use App\Models\ElectronicDocument;
use App\Models\ProInvoice;
use App\Models\ProSubscription;
use App\Models\User;
use App\Notifications\AccountantInvitation;
use App\Notifications\EInvoiceNotice;
use App\Services\EInvoicing\Example;
use App\Services\InvoiceFollowUpService;
use App\Services\PurchaseAlerts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

final class FinanceWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $reader;

    private const PDF = "%PDF-1.6\n1 0 obj\n<<>>\nendobj\n%%EOF";

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-10 14:00:00'));
        Http::preventStrayRequests();
        Mail::fake();
        $this->owner = User::factory()->create(['is_active' => true]);
        $this->reader = User::factory()->create(['is_active' => true]);
        $this->actingAs($this->owner);
    }

    private function sale(array $attributes = []): ProInvoice
    {
        $invoice = Example::invoice('sale');
        $invoice->user_id = $this->owner->id;
        $invoice->forceFill($attributes)->save();

        return $invoice->refresh();
    }

    private function expense(array $values = []): ElectronicDocument
    {
        $this->post(route('pro.einvoices.purchase'), $values + [
            'pdf' => UploadedFile::fake()->createWithContent('facture.pdf', self::PDF),
            'number' => 'FOU-101', 'supplier' => 'Papeterie du Parc', 'kind' => '380', 'group' => 'none',
            'issued' => '2026-12-02', 'due' => '2026-12-13', 'total' => '120,75', 'net' => '100,00', 'alert_days' => 3,
        ])->assertSessionHasNoErrors();

        return ElectronicDocument::latest('id')->firstOrFail();
    }

    public function test_finances_separate_credits_instalments_and_scheduled_flows(): void
    {
        $invoice = $this->sale(['partial_received' => 35, 'credited_total' => 20, 'deposit_deducted' => 30, 'due_date' => today()->addDays(6)]);
        $invoice->receipts()->create(['reference' => fake()->uuid(), 'received_on' => '2026-12-05', 'settles' => false, 'amount' => 35, 'method' => 'virement']);
        $this->sale(['kind' => 'credit_note', 'status' => 'issued', 'total' => 20]);
        $this->sale(['status' => 'paid', 'paid_at' => '2026-11-20', 'finalized_at' => '2026-11-10']);
        $this->sale(['status' => 'draft', 'finalized_at' => null]);
        $this->sale(['user_id' => $this->reader->id]);
        $this->expense();
        $this->get(route('pro.finance.index'))->assertOk()->assertSee('Mes finances')
            ->assertViewHas('current', fn ($m) => $m['sales'] === 25000 && $m['receipts'] === 3500 && $m['purchases'] === 12075 && ! $m['paid'])
            ->assertViewHas('pending', fn ($p) => $p['soonIn'] === 21500 && $p['out'] === 12075 && ! $p['lateIn']);
        $this->get(route('pro.finance.index', ['month' => '2026-11']))->assertOk()->assertViewHas('current', fn ($m) => $m['receipts'] === 30000);
        $this->get(route('pro.finance.index', ['month' => '2032-04']))->assertSessionHasErrors('month');
        $this->get(route('pro.finance.reminders'))->assertOk()->assertSee('Papeterie du Parc');
        $this->actingAs($this->reader)->get(route('pro.finance.index'))->assertOk()->assertDontSee('FOU-101');
    }

    public function test_only_the_supplier_balance_is_still_due_after_an_advance(): void
    {
        $this->expense(['balance' => '80,00']);
        $this->get(route('pro.finance.index'))->assertOk()
            ->assertViewHas('current', fn ($m) => $m['purchases'] === 12075)
            ->assertViewHas('pending', fn ($p) => $p['soonOut'] === 8000);
        $this->post(route('pro.einvoices.purchase'), [
            'pdf' => UploadedFile::fake()->createWithContent('facture.pdf', self::PDF),
            'number' => 'FOU-102', 'supplier' => 'Papeterie du Parc', 'kind' => '380', 'group' => 'none',
            'issued' => '2026-12-02', 'total' => '120,75', 'balance' => '120,76',
        ])->assertSessionHasErrors('balance');
        $this->assertSame(1, ElectronicDocument::count());
    }

    public function test_recorded_payments_count_once_and_supplier_notifications_stop_when_paid(): void
    {
        $invoice = $this->sale(['status' => 'paid', 'paid_at' => today(), 'partial_received' => 100]);
        foreach ([100, 200] as $i => $amount) {
            $invoice->receipts()->create(['reference' => fake()->uuid(), 'received_on' => today(), 'settles' => (bool) $i, 'amount' => $amount, 'method' => 'virement']);
        }
        $doc = $this->expense();
        $this->patch(route('pro.einvoices.classify', $doc), ['group' => 'none', 'due' => '2026-12-13', 'paid' => '2026-12-10', 'alert_days' => 3, 'version' => 0])
            ->assertSessionHasNoErrors();
        $this->assertNull($doc->fresh()->purchase_alert_on);
        $this->assertSame(0, app(PurchaseAlerts::class)->run());
        $this->get(route('pro.finance.index'))->assertOk()->assertViewHas('current', fn ($m) => $m['receipts'] === 30000 && $m['paid'] === 12075);
    }

    public function test_purchase_reminder_is_private_and_sent_only_once(): void
    {
        $doc = $this->expense();
        $this->assertSame('2026-12-10', $doc->purchase_alert_on);
        $this->actingAs($this->reader)->put(route('pro.finance.plan', $doc), ['version' => 0, 'alert_days' => 0])->assertNotFound();
        $this->actingAs($this->owner)->put(route('pro.finance.plan', $doc), ['version' => 0, 'alert_days' => 1])->assertSessionHasNoErrors();
        $this->put(route('pro.finance.plan', $doc), ['version' => 0, 'alert_days' => 7])->assertSessionHasErrors('version');
        $service = app(PurchaseAlerts::class);
        $this->assertSame(0, $service->run());
        $this->travel(2)->days();
        $this->assertSame(1, $service->run());
        $this->assertSame(0, $service->run());
        $this->assertSame(1, $this->owner->notifications()->where('type', EInvoiceNotice::class)->count());
        $this->assertSame(0, $this->reader->notifications()->count());
        Mail::assertNothingSent();
    }

    public function test_owner_can_schedule_and_cancel_one_client_follow_up(): void
    {
        $invoice = $this->sale(['sent_to_email' => 'client@example.test', 'due_date' => today()->subDays(3)]);
        ProSubscription::create(['user_id' => $this->owner->id, 'plan' => 'monthly', 'amount' => 9.99, 'status' => 'active',
            'starts_at' => now()->subDay(), 'ends_at' => now()->addMonth()]);
        $this->get(route('pro.finance.reminders'))->assertOk()->assertSee('Programmer la relance');
        $this->put(route('pro.invoices.reminder', $invoice), ['enabled' => 1, 'reminder_days' => 2])->assertSessionHasErrors('reminder_days');
        $this->put(route('pro.invoices.reminder', $invoice), ['enabled' => 1, 'reminder_days' => 7])->assertSessionHasNoErrors();
        $service = app(InvoiceFollowUpService::class);
        $this->assertFalse($service->due()->exists());
        $this->travel(4)->days();
        $this->assertTrue($service->due()->exists());
        $this->travelBack();
        $this->travelTo(Carbon::parse('2026-12-10 14:01:00'));
        $this->put(route('pro.invoices.reminder', $invoice), ['enabled' => 0]);
        $this->assertFalse($invoice->fresh()->reminder_enabled);
        Mail::assertNothingSent();
    }

    private function invite(string $scope = 'both'): array
    {
        Notification::fake();
        $data = ['scope' => $scope, 'days' => 30, 'from_date' => '2026-12-01', 'to_date' => '2026-12-31', 'email' => $this->reader->email];
        $this->actingAs($this->owner)->post(route('pro.accounts.invite'), $data)->assertSessionHasErrors('consent');
        $this->post(route('pro.accounts.invite'), ['consent' => '1'] + $data)->assertSessionHasNoErrors()->assertRedirectToRoute('pro.accounts.index');
        $code = '';
        Notification::assertSentOnDemand(AccountantInvitation::class, function ($notice, $channels, $target) use (&$code) {
            $code = $notice->code;
            $this->assertSame(['mail'], $channels);
            $this->assertSame(['mail'], $notice->via($target));
            $this->assertStringContainsString('comptabilite', $notice->toMail($target)->actionUrl);

            return $target->routes['mail'] === $this->reader->email;
        });
        $grant = AccountantAccess::firstOrFail();
        $this->assertNotSame($code, $grant->code_digest);
        $this->assertNotSame($this->reader->email, $grant->getRawOriginal('recipient'));

        return [$grant, ['access_code' => $code]];
    }

    public function test_limited_access_requires_invited_account_and_code_and_checks_every_piece(): void
    {
        $sale = $this->sale();
        $other = $this->sale(['user_id' => $this->reader->id]);
        $old = $this->sale(['finalized_at' => '2026-11-01']);
        $draft = $this->sale(['status' => 'draft']);
        $cost = $this->expense();
        [$grant,$code] = $this->invite();
        $page = route('pro.accounts.show', $grant);
        $this->get(route('pro.accounts.index'))->assertOk()->assertSee('En attente');
        $this->post(route('pro.accounts.accept'), $code)->assertSessionHas('error');
        $this->actingAs($this->reader)->get($page)->assertNotFound();
        $this->post(route('pro.accounts.accept'), $code)->assertRedirect($page);
        $this->post(route('pro.accounts.accept'), $code)->assertSessionHas('error');
        $this->get($page)->assertOk()->assertSee('FOU-101');
        $this->get($page.'?kind=sales')->assertOk()->assertSee($sale->invoice_number)->assertDontSee($other->invoice_number)->assertDontSee($old->invoice_number);
        foreach ([$draft, $old, $other] as $hidden) {
            $this->get(route('pro.accounts.download', [$grant, 'sales', $hidden]))->assertNotFound();
            $this->post(route('pro.accounts.ask', [$grant, 'sales', $hidden]), ['question' => 'Document ?'])->assertNotFound();
        }
        $this->get(route('pro.accounts.download', [$grant, 'sales', $sale]))->assertDownload();
        $url = route('pro.accounts.download', [$grant, 'purchases', $cost]);
        $this->get($url)->assertOk()->assertContent(self::PDF);
        $this->post(route('pro.accounts.ask', [$grant, 'purchases', $cost]), ['question' => 'Pouvez-vous préciser la catégorie ?'])->assertSessionHas('success');
        $q = AccountantQuestion::firstOrFail();
        $this->assertStringNotContainsString('catégorie', $q->getRawOriginal('question'));
        $this->post(route('pro.accounts.answer', [$grant, $q]), ['answer' => 'Non'])->assertNotFound();
        $this->delete(route('pro.accounts.revoke', $grant))->assertNotFound();
        $this->actingAs($this->owner)->post(route('pro.accounts.answer', [$grant, $q]), ['answer' => 'Fournitures'])->assertSessionHas('success');
        $this->actingAs($this->reader)->get($page)->assertSee('Fournitures');
        $this->actingAs($this->owner)->delete(route('pro.accounts.revoke', $grant))->assertRedirect();
        $this->actingAs($this->reader)->get($url)->assertNotFound();
        $this->get($page)->assertNotFound();
    }

    public function test_invitation_cannot_be_accepted_after_seven_days(): void
    {
        [$grant, $code] = $this->invite();
        $grant->forceFill(['created_at' => now()->subDays(8)])->save();
        $this->actingAs($this->reader)->post(route('pro.accounts.accept'), $code)->assertSessionHas('error');
        $this->assertNull($grant->fresh()->reader_id);
    }

    public function test_supplier_access_excludes_documents_outside_the_authorized_period(): void
    {
        $outside = $this->expense(['issued' => '2026-11-30']);
        [$grant, $code] = $this->invite('purchases');
        $this->actingAs($this->reader)->post(route('pro.accounts.accept'), $code)->assertRedirectToRoute('pro.accounts.show', $grant);
        $this->get(route('pro.accounts.show', $grant))->assertOk()->assertDontSee('FOU-101');
        $this->get(route('pro.accounts.download', [$grant, 'purchases', $outside]))->assertNotFound();
        $this->post(route('pro.accounts.ask', [$grant, 'purchases', $outside]), ['question' => 'Quelle catégorie ?'])->assertNotFound();
        $this->assertSame(0, $grant->questions()->count());
    }

    public function test_restricted_scope_expiry_and_read_only_suspension(): void
    {
        $invoice = $this->sale();
        [$grant,$code] = $this->invite('purchases');
        $this->actingAs($this->reader)->post(route('pro.accounts.accept'), $code)->assertRedirectToRoute('pro.accounts.show', $grant);
        $this->get(route('pro.accounts.download', [$grant, 'sales', $invoice]))->assertNotFound();
        $this->get(route('pro.accounts.show', [$grant, 'kind' => 'sales']))->assertNotFound();
        DB::table('document_trials')->where('user_id', $this->owner->id)->update(['started_at' => now()->subDays(8)]);
        $this->get(route('pro.accounts.show', $grant))->assertNotFound();
        DB::table('document_trials')->where('user_id', $this->owner->id)->delete();
        $grant->update(['expires_at' => now()->subDay()]);
        $this->get(route('pro.accounts.show', $grant))->assertNotFound();
    }
}
