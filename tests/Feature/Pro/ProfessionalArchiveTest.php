<?php

namespace Tests\Feature\Pro;

use App\Models\ProfessionalFile;
use App\Models\ProInvoice;
use App\Models\User;
use App\Services\DocumentAccess;
use App\Services\EInvoicing\Archive;
use App\Services\EInvoicing\Example;
use App\Services\EInvoicing\InvoiceBundle;
use App\Services\ProfessionalArchive;
use App\Services\ProviderSubscriptionService;
use Illuminate\Encryption\Encrypter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

final class ProfessionalArchiveTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private ProInvoice $invoice;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Mail::fake();
        $this->user = User::factory()->completeForVerification()->create([
            'account_type' => 'professionnel', 'password' => bcrypt('password'),
        ]);
        $this->actingAs($this->user);
        $this->invoice = Example::invoice('sale');
        $this->invoice->user_id = $this->user->id;
        $this->invoice->client_email = 'client@example.test';
        $this->invoice->save();
    }

    public function test_private_first_pdf_survives_expiry_without_being_regenerated(): void
    {
        $pdf = $this->get(route('pro.invoices.download', $this->invoice))->assertOk()->getContent();
        $file = ProfessionalFile::sole();
        $this->assertSame('download', $file->origin);
        $this->assertStringNotContainsString('%PDF-', $file->content);
        $this->assertSame($pdf, $file->bytes());
        ProfessionalArchive::capture($this->invoice, '%PDF-different', 'email');
        $this->assertSame($pdf, $file->fresh()->bytes());
        $this->assertSame('available', DocumentAccess::for($this->user)['state']);
        DocumentAccess::begin($this->user);
        DB::table('document_trials')->where('user_id', $this->user->id)->update(['started_at' => now()->subDays(9)]);
        $this->get(route('pro.einvoices.archives'))->assertOk()->assertSee('Mes archives professionnelles')
            ->assertSee('Factures et avoirs Pro')->assertSee('Votre essai est terminé');
        $url = route('pro.einvoices.copies', ['invoice', $this->invoice->id]);
        $response = $this->get($url)->assertOk()->assertDownload();
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $path = $response->getFile()->getPathname();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path));
        $name = 'invoice-'.$this->invoice->id.'.pdf';
        $this->assertSame($pdf, $zip->getFromName($name));
        $this->assertSame(hash('sha256', $pdf), json_decode($zip->getFromName('SHA256.json'), true)[$name]);
        $this->assertSame($this->invoice->invoice_number, json_decode($zip->getFromName('inventaire.json'), true)[$name]['reference']);
        $zip->close();
        unlink($path);
        $this->assertSame('expired', DocumentAccess::for($this->user)['state']);
        $this->actingAs(User::factory()->create())->get($url)->assertNotFound();
        $this->get(route('pro.einvoices.copies', ['invoice', 'bad']))->assertNotFound();
        $this->get(route('pro.einvoices.copies', ['tools', '12']))->assertNotFound();
        Mail::assertNothingSent();
        Http::assertNothingSent();
    }

    public function test_preservation_is_idempotent_and_never_issues_drafts_or_repairs_corruption_silently(): void
    {
        $draft = $this->invoice->replicate();
        $draft->invoice_number = 'TEST-DRAFT';
        $draft->status = 'draft';
        $draft->finalized_at = null;
        $draft->save();
        $this->assertSame(1, ProfessionalArchive::check()['missing']);
        $this->artisan('documents:preserve')->expectsOutputToContain('créées 1')->assertSuccessful();
        $this->artisan('documents:preserve')->expectsOutputToContain('créées 0')->assertSuccessful();
        $this->assertSame('draft', $draft->fresh()->status);
        $this->get(route('pro.einvoices.copies', ['invoice', $draft->id]))->assertNotFound();
        $file = ProfessionalFile::sole();
        $this->assertSame('generated', $file->origin);
        $this->assertStringStartsWith('%PDF-', $file->bytes());
        $this->artisan('documents:check')->assertSuccessful();
        $this->assertDatabaseHas('professional_archive_checks', ['copies' => 1, 'missing' => 0, 'failed' => 0]);
        $file->update(['digest' => str_repeat('0', 64)]);
        $this->artisan('documents:check')->assertFailed();
        $this->assertDatabaseHas('professional_archive_checks', ['copies' => 0, 'failed' => 1]);
        $this->get(route('pro.einvoices.copies', ['invoice', $this->invoice->id]))
            ->assertRedirectToRoute('pro.einvoices.archives')->assertSessionHas('error');
        $this->assertDatabaseCount('document_trials', 0);
        $this->actingAs(User::factory()->principalAdmin()->create())->get(route('admin.einvoices'))
            ->assertOk()->assertSee('Vérifiez les journaux de conservation')->assertDontSee($this->invoice->client_email);
        Mail::assertNothingSent();
        Http::assertNothingSent();
    }

    public function test_uploads_are_private_owner_only_and_cannot_be_substituted(): void
    {
        Storage::fake('public');
        config(['filesystems.default' => 'public']);
        $bytes = "%PDF-1.7\nExemple confidentiel\n%%EOF";
        $this->post(route('pro.documents.store'), [
            'title' => 'Assurance privée', 'type' => 'insurance',
            'file' => UploadedFile::fake()->createWithContent('attestation.pdf', $bytes),
        ])->assertSessionHasNoErrors();
        $upload = $this->user->proDocuments()->sole();
        $url = route('pro.documents.download', $upload);
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->get($url)->assertOk()->assertContent($bytes)->assertDownload();
        $this->actingAs(User::factory()->create())->get($url)->assertNotFound();
        $file = ProfessionalFile::sole();
        $this->assertStringNotContainsString('confidentiel', $file->content);
        $other = ProfessionalFile::preserve(ProfessionalFile::keyFor($this->user->id, 'invoice', $this->invoice->id), 'generated', $bytes);
        $file->update(['content' => $other->content]);
        $this->actingAs($this->user)->get($url)->assertStatus(409);
        $this->delete(route('pro.documents.delete', $upload))->assertRedirectToRoute('pro.documents');
        $this->assertDatabaseMissing('professional_files', ['kind' => 'upload']);
        $this->assertDatabaseHas('professional_files', ['id' => $other->id]);
    }

    public function test_close_warns_before_subscription_cancellation_and_requires_specific_acknowledgment(): void
    {
        $this->mock(ProviderSubscriptionService::class)->shouldNotReceive('cancelForAccountDeletion');
        $this->get(route('settings.index'))->assertOk()->assertSee('confirm_archive_loss')->assertSee(route('pro.einvoices.archives'));
        $this->post(route('settings.delete-account'), ['confirm_delete' => 1, 'password' => 'password'])
            ->assertSessionHasErrors('delete');
        $this->assertDatabaseHas('users', ['id' => $this->user->id, 'deleted_at' => null]);
        $this->assertDatabaseHas('pro_invoices', ['id' => $this->invoice->id]);
        $this->actingAs(User::factory()->create())->get(route('settings.index'))->assertOk()->assertDontSee('confirm_archive_loss');
        Http::assertNothingSent();
    }

    public function test_confirmed_closure_removes_private_copies_only_for_the_closing_member(): void
    {
        ProfessionalArchive::catchUp(5);
        $other = User::factory()->create();
        $second = ProfessionalFile::preserve(ProfessionalFile::keyFor($other->id, 'invoice', '12'), 'generated', '%PDF-Other');
        $this->post(route('settings.delete-account'), [
            'confirm_delete' => 1, 'confirm_archive_loss' => 1, 'password' => 'password',
        ])->assertRedirectToRoute('homepage');
        $this->assertSoftDeleted($this->user);
        $this->assertSame($second->id, ProfessionalFile::sole()->id);
        $this->assertDatabaseMissing('pro_invoices', ['id' => $this->invoice->id]);
    }

    public function test_admin_cannot_accidentally_purge_a_members_documents(): void
    {
        $this->user->delete();
        $this->actingAs(User::factory()->principalAdmin()->create());
        $this->delete(route('admin.accounts.force-delete', $this->user))->assertSessionHas('error');
        $this->assertSoftDeleted($this->user);
        $this->assertDatabaseHas('pro_invoices', ['id' => $this->invoice->id]);
    }

    public function test_restore_isolated_encrypted_rows_needs_the_key_and_recovers_the_original_xml_and_journal(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            $this->markTestSkipped('Cet exercice utilise une seconde base SQLite éphémère.');
        }
        $default = DB::getDefaultConnection();
        $initial = Crypt::getFacadeRoot();
        $testKey = Encrypter::generateKey('AES-256-CBC');
        config(['database.connections.rehearsal' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'foreign_key_constraints' => false,
        ]]);
        try {
            Crypt::swap(new Encrypter($testKey, 'AES-256-CBC'));
            $doc = app(Archive::class)->member($this->user, $this->invoice->id, 'france', false, '0225:999999980');
            $xml = $doc->xml;
            $original = $doc->bytes();
            $this->assertSame(1, ProfessionalArchive::catchUp(5)['copied']);
            $copy = ProfessionalFile::sole()->bytes();
            $second = DB::connection('rehearsal');
            foreach (['users', 'pro_invoices', 'pro_quotes', 'pro_documents', 'tool_documents', 'professional_files',
                'electronic_documents', 'electronic_events', 'professional_archive_checks'] as $table) {
                $second->statement(DB::table('sqlite_master')->where('type', 'table')->where('name', $table)->value('sql'));
                foreach (DB::table($table)->get() as $row) {
                    $second->table($table)->insert((array) $row);
                }
            }
            DB::setDefaultConnection('rehearsal');
            Crypt::swap(new Encrypter(Encrypter::generateKey('AES-256-CBC'), 'AES-256-CBC'));
            $this->assertSame(2, ProfessionalArchive::check()['failed']);
            Crypt::swap(new Encrypter($testKey, 'AES-256-CBC'));
            $this->assertSame(['copies' => 1, 'originals' => 1, 'failed' => 0, 'missing' => 0], ProfessionalArchive::check());
            $this->assertSame($copy, ProfessionalFile::sole()->bytes());
            $path = InvoiceBundle::create($this->user, $doc->id);
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($path));
            $this->assertSame($original, $zip->getFromName("ventes/$doc->id/original.pdf"));
            $this->assertSame($xml, $zip->getFromName("ventes/$doc->id/factur-x.xml"));
            $this->assertStringContainsString($doc->digest, $zip->getFromName("ventes/$doc->id/journal.json"));
            $zip->close();
            unlink($path);
            DB::table('electronic_events')->where('token', 'original')->delete();
            $this->assertSame(1, ProfessionalArchive::check()['failed']);
        } finally {
            Crypt::swap($initial);
            DB::setDefaultConnection($default);
            DB::purge('rehearsal');
        }
    }
}
