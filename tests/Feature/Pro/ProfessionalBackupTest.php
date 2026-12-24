<?php

namespace Tests\Feature\Pro;

use App\Models\ProfessionalFile;
use App\Models\User;
use App\Services\EInvoicing\Archive;
use App\Services\EInvoicing\Example;
use App\Services\ProfessionalArchive;
use App\Services\Recovery\BackupStore;
use App\Services\Recovery\PrivateR2;
use App\Services\Recovery\SnapshotCodec;
use Aws\MockHandler;
use Aws\Result;
use Aws\S3\Exception\S3Exception;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class ProfessionalBackupTest extends TestCase
{
    use RefreshDatabase;

    private string $key;

    private BackupStore $store;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('UTC')->setDate(2026, 12, 23)->startOfDay());
        $this->member = User::factory()->completeForVerification()->create(['account_type' => 'professionnel']);
        $this->key = base64_encode(random_bytes(32));
        config(['document_backup' => [
            'enabled' => true, 'account' => str_repeat('b', 32), 'bucket' => 'private-test',
            'access' => 'test-only-access', 'secret' => 'test-only-secret', 'key' => $this->key,
        ]]);
        Storage::fake('backup-test');
        $this->store = new class implements BackupStore
        {
            public bool $broken = false;

            public function read(string $path): ?string
            {
                return Storage::disk('backup-test')->get($path);
            }

            public function create(string $path, string $bytes): void
            {
                if ($this->read($path) !== null) {
                    throw new RuntimeException('Unexpected overwrite');
                }
                Storage::disk('backup-test')->put($path, $this->broken ? 'corrupt' : $bytes);
            }
        };
        $this->app->instance(PrivateR2::class, $this->store);
    }

    private function pdf(User $owner, string $kind = 'quote'): ProfessionalFile
    {
        return ProfessionalFile::preserve(ProfessionalFile::keyFor($owner->id, $kind, '15'), 'download', '%PDF-private-fixture');
    }

    private function recover(string $index, string $key, ?string $output = null): Process
    {
        $command = [PHP_BINARY, base_path('scripts/recover-professional-documents.php'), $index];
        if ($output) {
            $command[] = $output;
        }
        // Separate PHP process, no database, no application bootstrap, no primary key.
        $process = new Process($command, base_path(), ['APP_KEY' => '', 'DB_CONNECTION' => 'unavailable']);
        $process->setInput($key."\n")->run();

        return $process;
    }

    public function test_recovers_exact_documents_xml_and_proofs_without_railway_or_app_key(): void
    {
        $user = $this->member;
        $invoice = Example::invoice('sale');
        $invoice->user_id = $user->id;
        $invoice->client_email = 'client@example.test';
        $invoice->save();
        $doc = app(Archive::class)->member($user, $invoice->id, 'france', false, '0225:999999980');
        ProfessionalArchive::capture($invoice, '%PDF-private-fixture', 'download');
        $copy = ProfessionalFile::sole();
        $this->pdf($user, 'upload');
        $closed = User::factory()->create();
        $this->pdf($closed);
        $closed->delete();
        app(Archive::class)->receive($user, ['id' => 28], '%PDF-sandbox', 'pdf');

        $this->artisan('documents:backup')->assertSuccessful();
        $run = PrivateR2::status()['success'];
        $this->assertSame(2, (int) $run->documents);
        $disk = Storage::disk('backup-test');
        $this->assertCount(3, $disk->allFiles());
        foreach ($disk->allFiles() as $name) {
            $this->assertStringNotContainsString('private-fixture', $disk->get($name));
            $this->assertStringNotContainsString($doc->reference, $disk->get($name));
            $this->assertStringNotContainsString($user->email, $name);
        }
        $index = $disk->path($run->inventory);
        $dir = $disk->path('extracted');
        $this->assertFalse($this->recover($index, base64_encode(random_bytes(32)), $dir)->isSuccessful());
        $this->assertDirectoryDoesNotExist($dir);
        $recovered = $this->recover($index, $this->key, $dir);
        $this->assertTrue($recovered->isSuccessful(), $recovered->getErrorOutput());
        $this->assertSame($copy->bytes(), file_get_contents("$dir/$user->id-invoice-$copy->id/copie.pdf"));
        $dossier = "$dir/$user->id-electronic-$doc->id";
        $this->assertSame($doc->bytes(), file_get_contents("$dossier/original.pdf"));
        $this->assertSame($doc->verifiedXml(), file_get_contents("$dossier/factur-x.xml"));
        $this->assertStringContainsString($doc->digest, file_get_contents("$dossier/dossier.json"));
        $this->assertFalse($this->recover($index, $this->key, $dir)->isSuccessful());

        $this->artisan('documents:backup')->assertSuccessful();
        $this->assertSame(0, (int) PrivateR2::status()['success']->added);
        Archive::log($doc, 'another', 'download', ['test' => 'changed']);
        $this->artisan('documents:backup')->assertSuccessful();
        $this->assertSame(1, (int) PrivateR2::status()['success']->added);
        $this->assertTrue($this->recover($index, $this->key)->isSuccessful());
        $this->travel(32)->days();
        $this->artisan('documents:backup')->assertSuccessful();
        $this->assertSame(2, (int) PrivateR2::status()['success']->added);
    }

    public function test_recovery_drill_verifies_exact_inventory_and_alerts_on_missing_or_changed_copies(): void
    {
        $this->pdf($this->member);
        $this->pdf(User::factory()->create());
        $this->artisan('documents:backup')->assertSuccessful();
        $disk = Storage::disk('backup-test');
        $before = $disk->allFiles();
        $this->artisan('documents:restore-check')->assertSuccessful();
        $status = PrivateR2::status();
        $this->assertSame(2, $status['recovery']->documents);
        $this->assertSame($status['success']->id, $status['recovery']->run_id);
        $this->assertTrue((bool) $status['recovery']->passed);
        $this->assertSame($before, $disk->allFiles());
        $this->assertNull(PrivateR2::issue());
        $this->actingAs(User::factory()->principalAdmin()->create())->get(route('admin.einvoices'))
            ->assertOk()->assertSee('Restauration vérifiée en mémoire')->assertDontSee($status['success']->inventory);
        $path = $disk->allFiles('v1/documents')[0];
        $disk->put($path, 'damaged');
        $this->artisan('documents:restore-check')->assertFailed();
        $this->assertFalse(PrivateR2::hasRecentBackup());
        $this->assertSame('Restauration à contrôler', PrivateR2::issue());
        $this->assertSame('damaged', $disk->get($path));
        $disk->delete($path);
        $this->artisan('documents:restore-check')->assertFailed();
        $this->assertDatabaseCount('professional_recovery_checks', 3);
        $this->assertDatabaseCount('professional_backup_runs', 1);
    }

    public function test_recovery_is_scoped_to_the_current_destination_and_fails_closed(): void
    {
        config(['document_backup.enabled' => false]);
        $this->artisan('documents:restore-check')->assertFailed();
        $this->assertDatabaseCount('professional_recovery_checks', 0);
        config(['document_backup.enabled' => true]);
        $this->artisan('documents:restore-check')->assertFailed();
        $this->pdf($this->member);
        $this->artisan('documents:backup')->assertSuccessful();
        \Illuminate\Support\Facades\DB::table('professional_backup_runs')->update(['documents' => 999]);
        $this->artisan('documents:restore-check')->assertFailed();
        config(['document_backup.key' => base64_encode(random_bytes(32))]);
        $this->assertNull(PrivateR2::status()['recovery']);
        $this->assertNull(PrivateR2::status()['success']);
    }

    public function test_public_protection_message_requires_recent_success(): void
    {
        $this->pdf($this->member);
        $guide = route('tools.e-invoicing');
        $this->get($guide)->assertOk()->assertDontSee('copie de secours chiffrée');
        $this->artisan('documents:backup')->assertSuccessful();
        $this->get($guide)->assertOk()->assertSee('copie de secours chiffrée')->assertDontSee($this->key);
        $this->travel(37)->hours();
        $this->get($guide)->assertOk()->assertDontSee('copie de secours chiffrée');
    }

    public function test_never_overwrites_corruption_and_keeps_last_success_separate_from_failures(): void
    {
        $this->pdf($this->member);
        $this->artisan('documents:backup')->assertSuccessful();
        $disk = Storage::disk('backup-test');
        $first = PrivateR2::status()['success'];
        $object = $disk->allFiles('v1/documents')[0];
        $disk->put($object, 'bad');
        $this->artisan('documents:backup')->assertFailed();
        $this->assertSame('bad', $disk->get($object));
        $this->assertFalse($this->recover($disk->path($first->inventory), $this->key)->isSuccessful());
        $this->assertCount(2, $disk->allFiles());
        $this->assertNull(PrivateR2::status()['latest']->inventory);
        $this->assertFalse(PrivateR2::hasRecentBackup());
        $this->assertSame($first->id, PrivateR2::status()['success']->id);
        $this->travel(37)->hours();
        $this->actingAs(User::factory()->principalAdmin()->create())->get(route('admin.einvoices'))
            ->assertOk()->assertSee('Dernière tentative en échec')->assertSee('depuis plus de 36 heures')
            ->assertDontSee($first->inventory)->assertDontSee($this->key)->assertDontSee('test-only-secret');
        config(['document_backup.key' => base64_encode(random_bytes(32))]);
        $this->assertNull(PrivateR2::status()['success']);
    }

    public function test_independent_read_only_check_verifies_the_entire_set_and_rejects_a_swapped_object(): void
    {
        $this->pdf($this->member);
        $this->pdf(User::factory()->create());
        $this->artisan('documents:backup')->assertSuccessful();
        $index = PrivateR2::status()['success']->inventory;
        $disk = Storage::disk('backup-test');
        $before = $disk->allFiles();
        $codec = new SnapshotCodec($this->key);
        $requests = [];
        $read = function ($path) use (&$requests) {
            $requests[] = $path;

            return $this->store->read($path);
        };
        $this->assertSame(2, $codec->verify($index, $read));
        $this->assertSame($index, $requests[0]);
        $this->assertEqualsCanonicalizing($before, $requests);
        $this->assertSame($before, $disk->allFiles());
        $this->expectException(RuntimeException::class);
        $codec->verify($index, fn ($path) => $read($path === $requests[2] ? $requests[1] : $path));
    }

    public function test_recovery_rejects_an_untrusted_endpoint_or_path_before_any_network_call(): void
    {
        $config = config('document_backup');
        $this->assertInstanceOf(\Closure::class, PrivateR2::reader($config));
        try {
            (new SnapshotCodec($this->key))->verify('v1/inventaires/../example', fn () => $this->fail('Unexpected read'));
            $this->fail('Unexpected inventory accepted');
        } catch (RuntimeException $error) {
            $this->assertSame('Chemin d’inventaire invalide.', $error->getMessage());
        }
        $this->expectException(RuntimeException::class);
        PrivateR2::reader(['account' => 'example.test/'] + $config);
    }

    public function test_empty_missing_or_unreadable_sources_and_failed_uploads_never_produce_a_valid_inventory(): void
    {
        $this->artisan('documents:backup')->assertFailed();
        $file = $this->pdf($this->member);
        $this->store->broken = true;
        $this->artisan('documents:backup')->assertFailed();
        $this->store->broken = false;
        $file->update(['digest' => str_repeat('a', 64)]);
        $this->artisan('documents:backup')->assertFailed();
        $invoice = Example::invoice('sale');
        $invoice->user_id = $this->member->id;
        $invoice->client_email = 'client@example.test';
        $invoice->save();
        $file->delete();
        $this->assertSame(1, ProfessionalArchive::missingPdfs());
        $this->artisan('documents:backup')->assertFailed();
        $this->assertNull(PrivateR2::status()['success']);
        $this->assertCount(1, Storage::disk('backup-test')->allFiles());
    }

    public function test_configuration_is_isolated_and_probe_does_not_send_documents(): void
    {
        $this->pdf($this->member);
        config(['document_backup.enabled' => false]);
        $this->artisan('documents:backup')->assertFailed();
        $this->artisan('documents:backup --probe')->assertSuccessful();
        $disk = Storage::disk('backup-test');
        $this->assertCount(1, $disk->allFiles());
        $this->assertStringStartsWith('v1/sondes/', $disk->allFiles()[0]);
        $this->assertDatabaseCount('professional_backup_runs', 0);
        config(['document_backup.enabled' => true, 'filesystems.disks.s3.bucket' => 'public-test']);
        foreach ([
            'key' => base64_encode(app('encrypter')->getKey()), 'account' => 'other.example',
            'bucket' => 'public-test', 'secret' => '', 'access' => '',
        ] as $field => $bad) {
            $before = config('document_backup.'.$field);
            config(['document_backup.'.$field => $bad]);
            $this->assertNull(PrivateR2::target());
            $this->artisan('documents:backup --probe')->assertFailed();
            config(['document_backup.'.$field => $before]);
        }
        $this->assertCount(1, $disk->allFiles());
        $this->assertNotNull(PrivateR2::target());
    }

    public function test_s3_request_is_european_create_only_and_access_denied_is_not_a_missing_copy(): void
    {
        $r2 = new PrivateR2;
        $client = (new \ReflectionProperty($r2, 'client'))->getValue($r2);
        $mock = new MockHandler;
        $client->getHandlerList()->setHandler($mock);
        $mock->append(new Result);
        $r2->create('v1/example.pkj', 'fixture');
        $request = $mock->getLastRequest();
        $this->assertSame(str_repeat('b', 32).'.eu.r2.cloudflarestorage.com', $request->getUri()->getHost());
        $this->assertSame('/private-test/v1/example.pkj', $request->getUri()->getPath());
        $this->assertSame('https', $request->getUri()->getScheme());
        $this->assertSame('*', $request->getHeaderLine('If-None-Match'));
        $this->assertFalse($request->hasHeader('x-amz-acl'));
        $mock->append(new Result(['Body' => 'encrypted']));
        $this->assertSame('encrypted', $r2->read('v1/example.pkj'));
        foreach ([404 => 'NoSuchKey', 403 => 'AccessDenied'] as $status => $code) {
            $mock->append(new S3Exception('mock', $client->getCommand('GetObject'), [
                'response' => new Response($status), 'code' => $code,
            ]));
        }
        $this->assertNull($r2->read('v1/missing.pkj'));
        $this->expectException(S3Exception::class);
        $r2->read('v1/forbidden.pkj');
    }
}
