<?php

namespace Tests\Feature\Tools;

use App\Models\PdfFormDraft;
use App\Models\User;
use App\Support\DemandPublicationContinuation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class PdfFormDraftTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/outils/formulaires/brouillons';
    private const PDF = "%PDF-1.6\nTEST FORMULAIRE\n%%EOF";
    private const META = ['name' => 'Exemple personnel.pdf', 'pages' => 12];

    private function account(User $user, int $revision = 0): void
    {
        $this->actingAs($user)->withHeaders([
            'Accept' => 'application/json',
            'X-Form-Owner' => (string) $user->id, 'X-Form-Revision' => (string) $revision,
        ]);
    }

    private function upload(string $url, string $bytes = self::PDF, int $part = 0, string $asset = 'source')
    {
        return $this->post($url.'/pieces', [
            'chunk' => UploadedFile::fake()->createWithContent('chunk.bin', $bytes),
            'asset' => $asset, 'part' => $part,
        ]);
    }

    private function payload(int $page = 1): array
    {
        return ['payload' => json_encode([
            'version' => 1, 'position' => ['page' => $page, 'serial' => 1, 'zoom' => 1, 'x' => 0, 'y' => .37],
            'values' => [['field-1', 'Nom confidentiel']], 'colors' => [], 'formats' => [], 'marks' => [],
            'assets' => ['source' => strlen(self::PDF)],
        ])];
    }

    public function test_tools_home_has_a_hidden_resume_section_without_embedding_document_data(): void
    {
        $this->withoutVite();
        $this->get(route('tools.index'))->assertOk()
            ->assertSee('id="work-resume" aria-labelledby="work-title" hidden', false)
            ->assertSee('Reprendre mon travail')
            ->assertSee('class="work-delete" aria-haspopup="dialog"', false)
            ->assertSee('Supprimer ce brouillon ?')
            ->assertSee('id="work-cancel" autofocus', false)
            ->assertSee('data-form-url="'.route('tools.pdf-form').'"', false)
            ->assertSee('data-editor-url="'.route('tools.pdf-editor').'"', false);
        $this->get(route('tools.convert'))->assertOk()->assertDontSee('id="work-resume"', false);

        $this->account(User::factory()->create());
        $url = self::API.'/'.$this->postJson(self::API, self::META)->json('id');
        $this->upload($url)->assertOk();
        $this->postJson($url, $this->payload())->assertOk();
        $this->get(route('tools.index'))->assertOk()
            ->assertSee('id="work-resume"', false)
            ->assertDontSee(self::META['name'])->assertDontSee('Nom confidentiel');
    }

    public function test_preview_is_private_bound_to_the_saved_revision_and_optional(): void
    {
        $jpeg = 'data:image/jpeg;base64,'.base64_encode(UploadedFile::fake()->image('page.jpg', 180, 260)->get());
        $owner = User::factory()->create();
        $this->getJson(self::API.'/'.fake()->uuid().'/apercu')->assertUnauthorized();
        $this->account($owner);
        $id = $this->postJson(self::API, self::META)->assertCreated()->json('id');
        $url = self::API.'/'.$id;
        $this->getJson($url.'/apercu')->assertNotFound();
        $this->upload($url)->assertOk();
        $this->postJson($url, $this->payload() + ['thumbnail' => $jpeg])->assertOk();
        $this->getJson($url.'/apercu')->assertConflict();
        $this->assertStringNotContainsString($jpeg, DB::table('pdf_form_drafts')->value('answers'));
        $this->account(User::factory()->create(), 1);
        $this->getJson($url.'/apercu')->assertNotFound();
        $this->account($owner, 1);
        $this->getJson(route('editor-drafts.index').'/'.$id.'/apercu')->assertNotFound();
        $this->getJson(self::API)->assertOk()->assertJsonMissingPath('items.0.thumbnail');
        $this->getJson($url)->assertOk()->assertJsonMissingPath('payload.thumbnail');
        $this->getJson($url.'/apercu')->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertExactJson(['thumbnail' => $jpeg, 'size' => strlen(self::PDF)]);

        $this->postJson($url, $this->payload(4) + ['thumbnail' => 'data:image/jpeg;base64,bad'])->assertOk();
        $this->account($owner, 2);
        $this->getJson($url.'/apercu')->assertOk()->assertJsonPath('thumbnail', null);
        $this->getJson($url)->assertOk()->assertJsonPath('page', 4);
        $this->deleteJson($url)->assertOk();
        $this->getJson($url.'/apercu')->assertNotFound();
    }

    public function test_private_encrypted_sync_with_stale_version_and_other_account_isolation(): void
    {
        $this->getJson(self::API)->assertUnauthorized();
        $this->postJson(self::API, self::META)->assertUnauthorized();
        $owner = User::factory()->create();
        $this->account($owner);
        $this->getJson(self::API)->assertOk()->assertJsonCount(0, 'items');
        $id = $this->postJson(self::API, self::META)->assertCreated()->json('id');
        $url = self::API.'/'.$id;
        $this->postJson($url, $this->payload())->assertUnprocessable();
        $this->getJson(self::API)->assertJsonCount(0, 'items');
        $this->upload($url, 'invalid')->assertUnprocessable();
        $this->upload($url)->assertOk();
        $this->postJson($url, $this->payload(12))->assertUnprocessable();
        $this->postJson($url, $this->payload())->assertOk()->assertJsonPath('revision', 1);
        $this->postJson($url, $this->payload())->assertConflict();
        $this->deleteJson($url)->assertConflict();
        $row = DB::table('pdf_form_drafts')->first();
        $this->assertStringNotContainsString('confidentiel', $row->answers);
        $this->assertStringNotContainsString('Exemple personnel', $row->name);
        $this->assertStringNotContainsString('TEST FORMULAIRE', DB::table('pdf_form_parts')->value('content'));

        $other = User::factory()->create();
        $this->actingAs($other)->postJson(self::API, self::META)->assertForbidden();
        $this->account($other, 1);
        $this->getJson(self::API)->assertJsonCount(0, 'items');
        $this->getJson($url)->assertNotFound();
        $this->getJson($url.'/pieces/source')->assertNotFound();
        $this->postJson($url, $this->payload())->assertNotFound();
        $this->upload($url)->assertNotFound();
        $this->deleteJson($url)->assertNotFound();

        $this->account($owner, 1);
        $this->getJson(self::API)->assertJsonPath('items.0.id', $id)->assertDontSee('confidentiel');
        $this->getJson($url)->assertJsonPath('payload.values.0.1', 'Nom confidentiel')
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->getJson($url.'/pieces/source')->assertStreamedContent(self::PDF);
        $this->upload($url)->assertConflict();
        $this->postJson($url, $this->payload(8))->assertOk()->assertJsonPath('revision', 2);
        $this->account($owner, 2);
        $this->deleteJson($url)->assertOk();
        $this->assertDatabaseCount('pdf_form_parts', 0);
        $this->assertDatabaseCount('pdf_form_drafts', 0);
    }

    public function test_partial_uploads_expire_and_completed_drafts_are_inaccessible_after_seven_days(): void
    {
        $owner = User::factory()->create();
        $this->account($owner);
        $url = self::API.'/'.$this->postJson(self::API, self::META)->json('id');
        $this->upload($url)->assertOk();
        $this->postJson($url, $this->payload())->assertOk();
        $this->postJson(self::API, self::META)->assertCreated();
        $this->travel(2)->hours();
        PdfFormDraft::pruneExpired();
        $this->assertDatabaseCount('pdf_form_drafts', 1);
        $this->travel(7)->days();
        $this->flushSession();
        $this->account($owner, 1);
        $this->getJson($url)->assertNotFound();
        $this->getJson($url.'/apercu')->assertNotFound();
        $this->getJson(self::API)->assertJsonCount(0, 'items');
        PdfFormDraft::pruneExpired();
        $this->assertDatabaseCount('pdf_form_parts', 0);
    }

    public function test_editor_sync_preserves_edits_and_isolates_tools_accounts_and_revisions(): void
    {
        $api = route('editor-drafts.index');
        $this->getJson($api)->assertUnauthorized();
        $owner = User::factory()->create();
        $this->account($owner);
        $id = $this->postJson($api, self::META)->assertCreated()->json('id');
        $url = $api.'/'.$id;
        $this->upload($url, "\x89PNG\r\n\x1a\n")->assertUnprocessable();
        $this->upload($url)->assertOk();
        $data = json_decode($this->payload()['payload'], true);
        $data['values'] = [];
        $edit = ['kind' => 'print', 'text' => 'Texte personnel', 'x' => 80.4, 'y' => 120, 'w' => 95, 'h' => 10];
        $data['marks'][] = ['type' => 'edit', 'page' => 1, 'edit' => $edit, 'value' => true];
        $payload = ['payload' => json_encode($data)];
        $this->postJson($url, $payload)->assertOk()->assertJsonPath('revision', 1);
        $this->postJson($url, $payload)->assertConflict();
        $this->assertStringNotContainsString('Texte personnel', DB::table('pdf_form_drafts')->where('id', $id)->value('answers'));
        $this->account($owner, 1);
        $this->getJson($api)->assertJsonCount(1, 'items');
        $this->getJson($url.'/apercu')->assertOk()->assertExactJson(['thumbnail' => null, 'size' => strlen(self::PDF)]);
        $this->getJson(self::API)->assertJsonCount(0, 'items');
        $this->getJson(self::API.'/'.$id.'/pieces/source')->assertNotFound();
        $this->deleteJson(self::API.'/'.$id)->assertNotFound();
        $data['marks'][0]['type'] = 'text';
        $this->postJson($url, ['payload' => json_encode($data)])->assertUnprocessable();
        $this->getJson($url)->assertOk()->assertJsonPath('payload.marks.0.edit.text', 'Texte personnel');
        $this->getJson($url.'/pieces/source')->assertStreamedContent(self::PDF);
        $this->account(User::factory()->create(), 1);
        $this->getJson($url)->assertNotFound();
        $this->travel(8)->days();
        $this->flushSession();
        $this->account($owner, 1);
        $this->getJson($url)->assertNotFound();
    }

    public function test_editor_login_returns_to_the_editor(): void
    {
        $this->get(route('login', ['continue' => 'pdf-editor', 'from_tool' => 'pdf-editor']))->assertOk();
        $this->actingAs(User::factory()->create());
        $this->assertSame(route('tools.pdf-editor'), DemandPublicationContinuation::destination(request()));
    }

    public function test_form_login_returns_to_a_fixed_tool_url(): void
    {
        $this->get(route('login', ['continue' => 'pdf-form', 'from_tool' => 'pdf-form']))->assertOk();
        $this->actingAs(User::factory()->create());
        $this->assertSame(route('tools.pdf-form'), DemandPublicationContinuation::destination(request()));
    }

    public function test_an_incomplete_update_cannot_replace_a_working_draft_or_expose_uncommitted_images(): void
    {
        $owner = User::factory()->create();
        $this->account($owner);
        $url = self::API.'/'.$this->postJson(self::API, self::META)->json('id');
        $this->upload($url)->assertOk();
        $this->postJson($url, $this->payload())->assertOk();
        $this->account($owner, 1);
        $image = 'afe7207c-c973-4d34-a276-0f129c36aa35';
        $bytes = "\x89PNG\r\n\x1a\n".'test';
        $this->upload($url, $bytes, 0, $image)->assertOk();
        $this->getJson($url.'/pieces/'.$image)->assertNotFound();
        $data = json_decode($this->payload()['payload'], true);
        $data['assets'][$image] = 900;
        $data['marks'][] = ['type' => 'photo', 'value' => $image, 'page' => 0];
        $this->postJson($url, ['payload' => json_encode($data)])->assertUnprocessable();
        $this->getJson($url)->assertJsonPath('revision', 1)->assertJsonPath('payload.marks', []);
        $data['assets'][$image] = strlen($bytes);
        $this->postJson($url, ['payload' => json_encode($data)])->assertOk();
        $this->account($owner, 2);
        $this->getJson($url.'/pieces/'.$image)->assertStreamedContent($bytes);
        $this->upload($url, $bytes, 1, $image)->assertConflict();
        $this->postJson($url, $this->payload())->assertOk();
        $this->assertDatabaseCount('pdf_form_parts', 1);
        DB::table('users')->where('id', $owner->id)->delete();
        $this->assertDatabaseCount('pdf_form_drafts', 0);
        $this->assertDatabaseCount('pdf_form_parts', 0);
    }
}
