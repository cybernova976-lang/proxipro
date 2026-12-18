<?php

namespace Tests\Feature\Tools;

use App\Models\ToolDocument;
use App\Models\Transaction;
use App\Models\User;
use App\Services\DocumentAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ToolUsageReportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withCookie(ToolDocument::COOKIE, str_repeat('b', 64));
    }

    private function event(string $page, string $event = 'view'): void
    {
        $this->postJson(route('tool-usage.store'), compact('page', 'event') + ['mode' => 'browser'])->assertNoContent();
    }

    public function test_compression_reports_the_outcome_without_receiving_file_details(): void
    {
        $this->withoutVite();
        $this->event('compress', 'size_met');
        $this->event('compress', 'size_miss');
        $this->event('compress', 'size_already');
        $this->event('pdf-compressor', 'size_met');
        $this->postJson(route('tool-usage.store'), [
            'page' => 'compress', 'mode' => 'browser', 'event' => 'size_met', 'bytes' => 999,
        ])->assertStatus(422);
        $this->actingAs(User::factory()->principalAdmin()->create());
        $this->get(route('admin.tools', ['outil' => 'compress']))->assertOk()
            ->assertSee('Compression avec une taille maximale')->assertSee('Clics de téléchargement local')
            ->assertViewHas('summary', fn ($s) => $s['size_met'] === 1 && $s['size_miss'] === 1 && $s['size_already'] === 1);
        $this->get(route('admin.tools', ['outil' => 'photo-editor']))->assertOk()
            ->assertDontSee('Compression avec une taille maximale');
    }

    public function test_period_deduplication_filters_and_csv_have_no_form_data(): void
    {
        $this->withoutVite();
        $this->event('index');
        $this->event('index', 'model');
        $this->event('create-invoice');
        $this->event('create-invoice');
        $this->event('create-invoice', 'start');
        $this->post(route('tool-documents.store', 'invoice'), ['subject' => 'Donnée confidentielle'])->assertStatus(422);
        $this->travel(1)->day();
        $this->event('create-invoice');
        $this->actingAs(User::factory()->principalAdmin()->create());
        $this->get(route('admin.tools', ['period' => 7]))->assertOk()->assertSee('Résultats par page')
            ->assertViewHas('summary', fn ($s) => $s['visitor'] === 1 && $s['view'] === 4 && $s['start'] === 1 && $s['model'] === 1
                && $s['submit'] === 1 && $s['invalid'] === 1 && $s['free'] === 0)
            ->assertViewHas('days', fn ($days) => array_sum(array_column($days, 'visitor')) === 2);
        $this->get(route('admin.tools', ['period' => 1]))->assertOk()
            ->assertViewHas('summary', fn ($s) => $s['visitor'] === 1 && $s['view'] === 1 && $s['submit'] === 0);
        $this->get(route('admin.tools', ['outil' => 'create-invoice']))->assertOk()
            ->assertViewHas('summary', fn ($s) => $s['visitor'] === 1 && $s['view'] === 3);
        $csv = $this->get(route('admin.tools', ['outil' => 'create-invoice', 'format' => 'csv']))->assertOk()->streamedContent();
        $this->assertStringContainsString('Formulaires commencés', $csv);
        $this->assertStringNotContainsString('Donnée confidentielle', $csv);
        $this->assertStringNotContainsString('Prokejem Outils', $csv);
    }

    public function test_specialised_tools_keep_their_own_counts_without_the_contents_of_the_document(): void
    {
        $this->withoutVite();
        $this->event('vat-calculator');
        $this->event('vat-calculator', 'calculate');
        $this->event('quote-to-invoice');
        $this->post(route('tool-documents.store', 'invoice'), [
            'tool_page' => 'quote-to-invoice', 'reference' => 'DEV-PRIVE-99',
        ])->assertStatus(422)->assertSee('data-count-view="0"', false);

        $this->actingAs(User::factory()->principalAdmin()->create());
        $this->get(route('admin.tools', ['outil' => 'vat-calculator']))->assertOk()
            ->assertViewHas('summary', fn ($s) => $s['calculate'] === 1 && $s['submit'] === 0);
        $this->get(route('admin.tools', ['outil' => 'quote-to-invoice']))->assertOk()
            ->assertViewHas('summary', fn ($s) => $s['view'] === 1 && $s['submit'] === 1 && $s['invalid'] === 1)
            ->assertDontSee('DEV-PRIVE-99');
        $this->get(route('admin.tools', ['outil' => 'create-invoice']))->assertOk()
            ->assertViewHas('summary', fn ($s) => $s['submit'] === 0);
    }

    public function test_browser_cannot_send_private_fields_or_fabricate_business_events(): void
    {
        $url = route('tool-usage.store');
        $data = ['page' => 'create-quote', 'mode' => 'browser'];
        foreach (['register','login','paid','trial','free','checkout','submit'] as $event) {
            $this->postJson($url, $data + compact('event'))->assertStatus(422);
        }
        $this->postJson($url, $data + ['event' => 'view', 'filename' => 'secret'])->assertStatus(422);
        $this->postJson($url, $data + ['event' => 'view'], ['DNT' => '1'])->assertNoContent();
        $this->postJson($url, $data + ['event' => 'view'], ['Sec-GPC' => '1'])->assertNoContent();
        $this->assertDatabaseMissing('usage_daily_metrics', ['event_name' => 'tool_view']);
        $this->event('create-quote');
        $this->postJson($url, ['event' => 'disable'])->assertNoContent();
        $this->post(route('tool-documents.store', 'quote'))->assertStatus(422);
        $this->assertDatabaseMissing('usage_daily_metrics', ['event_name' => 'tool_submit']);
    }

    public function test_only_first_subscription_payment_is_counted_for_a_measured_trial(): void
    {
        $this->withoutVite();
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $this->event('landing');
        $this->post(route('tool-documents.trial'))->assertRedirect(route('pro.dashboard'));
        $this->assertFalse(DocumentAccess::begin($owner));
        $this->travel(8)->days();
        foreach (['pending','completed','completed'] as $i => $status) {
            Transaction::create(['user_id' => $owner->id, 'amount' => 12.35, 'type' => 'SUBSCRIPTION',
                'status' => $status, 'description' => 'Test', 'stripe_session_id' => 'test_'.$i]);
        }
        $this->actingAs(User::factory()->principalAdmin()->create())->get(route('admin.tools', ['outil' => 'landing']))
            ->assertOk()->assertViewHas('summary', fn ($s) => $s['trial'] === 1 && $s['paid'] === 1 && $s['cents'] === 1235);
    }
}
