<?php

namespace Tests\Feature\Tools;

use App\Models\ToolDocument;
use App\Models\Transaction;
use App\Models\User;
use App\Services\DocumentAccess;
use App\Services\UsageAnalytics;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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

    public function test_report_tabs_share_the_selected_period_and_tool_for_a_read_only_admin(): void
    {
        $this->withoutVite();
        $page = $this->actingAs(User::factory()->delegatedAdmin('view_stats')->create())
            ->get(route('admin.tools', ['period' => 7, 'outil' => 'pdf-form']))
            ->assertOk()->assertSee('data-start="bilan"', false)
            ->assertSee('<form data-keep-panel action=', false)
            ->assertSee('name="period" value="7"', false)
            ->assertSee('value="pdf-form" selected', false)
            ->assertDontSee('ot-reset-dialog');
        foreach (['bilan', 'canaux', 'pages', 'evenements'] as $id) {
            $page->assertSee('href="#'.$id.'" id="tab-'.$id.'"', false);
            $this->assertSame(1, substr_count($page->getContent(), 'id="'.$id.'"'));
        }
    }

    public function test_reset_is_confirmed_principal_only_and_a_stale_form_cannot_reset_again(): void
    {
        $this->withoutVite();
        $url = route('admin.tools.reset');
        $payload = ['confirmation' => '1', 'depuis' => '0'];
        $this->post($url, $payload)->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->post($url, $payload)->assertForbidden();
        $this->actingAs(User::factory()->delegatedAdmin('view_stats')->create())
            ->get(route('admin.tools'))->assertOk()->assertDontSee('ot-reset-dialog');
        $this->post($url, $payload)->assertForbidden();
        $this->actingAs(User::factory()->principalAdmin()->create())
            ->get(route('admin.tools'))->assertOk()->assertSee('ot-reset-dialog')->assertSee('Remettre à zéro');
        $this->postJson($url, ['depuis' => 0])->assertUnprocessable();
        $this->get(route('admin.tools'))->assertViewHas('resetAt', null);
        $this->post($url, $payload)->assertRedirect(route('admin.tools'))->assertSessionHas('success');
        $first = $this->get(route('admin.tools'))->viewData('resetAt')->timestamp;
        $this->travel(2)->minutes();
        $this->post($url, $payload)->assertSessionHas('error');
        $this->get(route('admin.tools'))->assertViewHas('resetAt', fn ($at) => $at->timestamp === $first);
        $this->post($url, ['confirmation' => 1, 'depuis' => $first])->assertSessionHas('success');
        $this->get(route('admin.tools'))->assertViewHas('resetAt', fn ($at) => $at->timestamp > $first);
    }

    public function test_reset_splits_same_day_counts_globally_and_preserves_sessions_in_history_and_csv(): void
    {
        $this->withoutVite();
        $this->travelTo(today()->setTime(23, 59));
        $admin = User::factory()->principalAdmin()->create();
        $member = User::factory()->create();
        $this->actingAs($member);
        $this->event('index');
        $this->event('index', 'search');
        $this->event('pdf-form');
        $this->event('pdf-form', 'file');
        $filter = ['period' => 7, 'outil' => 'index'];
        $this->actingAs($admin)->post(route('admin.tools.reset'), $filter + ['confirmation' => 1, 'depuis' => 0])
            ->assertRedirect(route('admin.tools', $filter));
        $this->get(route('admin.tools'))->assertOk()->assertSee('Inclure les chiffres précédents')
            ->assertViewHas('summary', fn ($s) => array_sum($s) === 0)
            ->assertViewHas('devices', fn ($d) => array_sum($d) === 0)
            ->assertViewHas('days', fn ($d) => count($d) === 1 && array_sum(reset($d)) === 0);
        $csv = $this->get(route('admin.tools', ['format' => 'csv']))->streamedContent();
        $this->assertStringNotContainsString('Pages vues', $csv);

        // Same session, same day. The first page is still a new session
        // inside the new window, even if its previous visit was seconds ago.
        $this->actingAs($member);
        $this->event('index');
        $this->event('index');
        $this->event('index', 'open');
        $this->actingAs($admin)->get(route('admin.tools'))->assertOk()
            ->assertViewHas('summary', fn ($s) => $s['visitor'] === 1 && $s['view'] === 2 && $s['open'] === 1 && !$s['search'] && !$s['file'])
            ->assertViewHas('totals', fn ($t) => $t['index']['visitor'] === 1 && !$t['pdf-form']['visitor'])
            ->assertViewHas('devices', fn ($d) => array_sum($d) === 2);
        $this->get(route('admin.tools', ['cumul' => 1]))->assertSee('name="cumul" value="1"', false)
            ->assertViewHas('summary', fn ($s) => $s['visitor'] === 1 && $s['view'] === 4 && $s['file'] === 1)
            ->assertViewHas('days', fn ($d) => array_sum(array_column($d, 'visitor')) === 1);
        foreach ([0 => 2, 1 => 3] as $combined => $views) {
            $csv = $this->get(route('admin.tools', $filter + ['format' => 'csv', 'cumul' => $combined]))->streamedContent();
            $this->assertStringContainsString('"Pages vues";'.$views."\n", $csv);
            $this->assertSame(1, substr_count($csv, ';Sessions;1'));
        }

        $this->travel(2)->minutes();
        $this->actingAs($member);
        $this->event('pdf-form');
        $this->actingAs($admin)->get(route('admin.tools'))->assertOk()
            ->assertViewHas('summary', fn ($s) => $s['visitor'] === 1 && $s['view'] === 3)
            ->assertViewHas('days', fn ($d) => array_sum(array_column($d, 'visitor')) === 2)
            ->assertViewHas('totals', fn ($t) => $t['pdf-form']['visitor'] === 1);
        $this->get(route('admin.tools', ['period' => 1]))
            ->assertViewHas('summary', fn ($s) => $s['visitor'] === 1 && $s['view'] === 1);
        $this->get(route('admin.tools', ['historique' => 1]))
            ->assertViewHas('summary', fn ($s) => $s['visitor'] === 1 && $s['view'] === 5);
    }

    public function test_reset_only_filters_attributed_trials_and_first_payments_and_never_touches_billing(): void
    {
        $this->withoutVite();
        $this->travelTo(today()->setTime(12, 0));
        $first = User::factory()->create();
        $second = User::factory()->create();
        $subscribe = function (User $owner, string $ref) {
            Transaction::create(['user_id' => $owner->id, 'amount' => 12.35, 'type' => 'SUBSCRIPTION',
                'status' => 'completed', 'description' => 'Test', 'stripe_session_id' => $ref]);
        };
        DB::table('document_trials')->insert(['user_id' => $first->id, 'source' => 'landing', 'started_at' => now()]);
        $subscribe($first, 'before');
        $this->actingAs(User::factory()->principalAdmin()->create())
            ->post(route('admin.tools.reset'), ['confirmation' => 1, 'depuis' => 0])->assertSessionHas('success');
        $this->get(route('admin.tools'))->assertViewHas('summary', fn ($s) => !$s['trial'] && !$s['paid'] && !$s['cents']);
        $this->travel(1)->minute();
        $subscribe($first, 'renewal');
        DB::table('document_trials')->insert(['user_id' => $second->id, 'source' => 'landing', 'started_at' => now()]);
        $subscribe($second, 'after');
        $this->get(route('admin.tools'))->assertViewHas('summary', fn ($s) => $s['trial'] === 1 && $s['paid'] === 1 && $s['cents'] === 1235);
        $this->get(route('admin.tools', ['cumul' => 1]))->assertViewHas('summary', fn ($s) => $s['trial'] === 2 && $s['paid'] === 2 && $s['cents'] === 2470);
        $this->assertDatabaseCount('document_trials', 2);
        $this->assertDatabaseCount('transactions', 3);
    }

    public function test_admin_visits_and_interactions_are_ignored_even_if_the_script_is_replayed(): void
    {
        $this->withoutVite();
        $this->get(route('tools.index'))->assertOk()->assertSee('js/tool-usage.js');
        $this->event('index');
        $this->event('index');
        $this->event('create-quote');
        foreach ([User::factory()->principalAdmin()->create(), User::factory()->delegatedAdmin()->create(['admin_profile_visible' => true])] as $admin) {
            $this->actingAs($admin)->get(route('tools.index'))->assertOk()->assertDontSee('js/tool-usage.js');
            $this->event('index');
            $this->event('pdf-form');
            $this->event('pdf-form', 'file');
            $this->event('pdf-form', 'start');
            $this->post(route('tool-documents.store', 'quote'))->assertStatus(422);
        }
        $this->assertDatabaseHas('usage_daily_metrics', ['event_name' => 'tool_view', 'route_name' => 'tools.audience.index', 'count' => 2]);
        $this->assertDatabaseHas('usage_daily_metrics', ['event_name' => 'tool_visitor', 'route_name' => 'tools.audience.index.90', 'count' => 1]);
        $this->assertDatabaseMissing('usage_daily_metrics', ['route_name' => 'tools.audience.pdf-form']);
        $this->assertDatabaseMissing('usage_daily_metrics', ['event_name' => 'tool_submit']);
        $this->assertDatabaseMissing('usage_daily_metrics', ['event_name' => 'tool_invalid']);
    }

    public function test_admin_login_does_not_convert_a_guest_visit_and_logout_pauses_anonymous_tests_only(): void
    {
        $this->withoutVite();
        config(['admin.principal_admin.email' => 'administration@example.test']);
        $admin = User::factory()->principalAdmin()->create(['is_active' => true, 'password' => 'audience-test-2026']);
        $this->event('index');
        $this->get(route('login', ['from_tool' => 'index']))->assertOk();
        $login = $this->post(route('login'), ['email' => $admin->email, 'password' => 'audience-test-2026'])
            ->assertSessionHasNoErrors()->assertRedirect(route('tools.index'));
        $this->assertAuthenticatedAs($admin);
        $cookie = \App\Services\PrincipalDevices::COOKIE;
        $this->withCookie($cookie, $login->getCookie($cookie)->getValue());
        $this->get(route('legal.cookies'))->assertOk()->assertSee('const excluded = true', false);
        $this->assertDatabaseHas('usage_daily_metrics', ['event_name' => 'tool_login_start', 'count' => 0]);
        $this->assertDatabaseMissing('usage_daily_metrics', ['event_name' => 'tool_login']);
        $this->post(route('logout'))->assertRedirect()->assertCookie(UsageAnalytics::EXCLUSION_COOKIE, '1');
        $this->assertGuest();
        $this->withCredentials()->withCookie(UsageAnalytics::EXCLUSION_COOKIE, '1');
        $this->get(route('tools.index'))->assertOk()->assertDontSee('js/tool-usage.js');
        $this->event('index');
        $this->assertDatabaseHas('usage_daily_metrics', ['event_name' => 'tool_view', 'count' => 0]);

        $this->actingAs(User::factory()->create())->get(route('tools.index'))->assertOk()->assertSee('js/tool-usage.js');
        $this->event('index');
        $this->assertDatabaseHas('usage_daily_metrics', ['event_name' => 'tool_view', 'count' => 1]);
    }

    public function test_regular_member_logout_does_not_exclude_guest_visits(): void
    {
        $this->actingAs(User::factory()->create())->post(route('logout'))
            ->assertRedirect()->assertCookieMissing(UsageAnalytics::EXCLUSION_COOKIE);
    }

    public function test_admin_timeout_also_pauses_anonymous_measurement_for_180_days(): void
    {
        $this->freezeTime();
        $this->actingAs(User::factory()->principalAdmin()->create())->getJson(route('auth.session-activity'))->assertOk();
        $this->withCredentials()->withCookie(config('session.cookie'), session()->getId());
        $this->travel(3)->hours();
        $response = $this->getJson(route('auth.session-activity'))->assertUnauthorized()
            ->assertCookie(UsageAnalytics::EXCLUSION_COOKIE, '1');
        $this->assertGuest();
        $this->assertSame(now()->addDays(180)->timestamp, $response->getCookie(UsageAnalytics::EXCLUSION_COOKIE)->getExpiresTime());
    }

    public function test_new_report_and_export_do_not_mix_in_legacy_counts_even_on_the_day_of_the_change(): void
    {
        $this->withoutVite();
        $day = today()->toDateString();
        foreach (['tools.index' => 22, 'tools.index.90' => 11, 'tools.all.90' => 11] as $route => $count) {
            DB::table('usage_daily_metrics')->insert([
                'metric_date' => $day, 'event_name' => $count === 22 ? 'tool_view' : 'tool_visitor',
                'route_name' => $route, 'device_type' => 'mobile', 'app_mode' => 'browser', 'count' => $count,
            ]);
        }
        $this->withSession(['tool_usage.days.index' => $day, 'tool_usage.days.all' => $day]);
        $this->event('index');
        $this->event('index');
        $this->actingAs(User::factory()->principalAdmin()->create());
        $this->get(route('admin.tools'))->assertOk()->assertSee('Administrateurs exclus')->assertSee('Inclure l’historique')
            ->assertViewHas('summary', fn ($s) => $s['visitor'] === 1 && $s['view'] === 2)
            ->assertViewHas('totals', fn ($t) => $t['index']['visitor'] === 1 && $t['index']['view'] === 2)
            ->assertViewHas('days', fn ($d) => $d[$day]['visitor'] === 1 && $d[$day]['view'] === 2)
            ->assertViewHas('devices', fn ($d) => $d['mobile'] === 0 && array_sum($d) === 2);
        $scope = ['outil' => 'index', 'period' => 1];
        $this->get(route('admin.tools', $scope + ['historique' => 1]))->assertOk()->assertSee('Historique inclus')
            ->assertSee('name="historique" value="1"', false)
            ->assertViewHas('summary', fn ($s) => $s['visitor'] === 12 && $s['view'] === 24)
            ->assertViewHas('devices', fn ($d) => $d['mobile'] === 22);
        foreach ([0 => 2, 1 => 24] as $history => $expected) {
            $csv = $this->get(route('admin.tools', $scope + ['format' => 'csv', 'historique' => $history]))
                ->assertOk()->streamedContent();
            $this->assertStringContainsString('"Pages vues";'.$expected."\n", $csv);
        }
    }

    public function test_selecting_and_then_filling_a_pdf_is_only_one_start(): void
    {
        $this->withoutVite();
        $this->event('pdf-form');
        $this->event('pdf-form', 'file');
        $this->event('pdf-form', 'start');
        $report = $this->actingAs(User::factory()->principalAdmin()->create())
            ->get(route('admin.tools', ['outil' => 'pdf-form']))->assertOk()
            ->assertSee('Sélections de fichier')->assertSee('Formulaires commencés')
            ->assertViewHas('summary', fn ($s) => $s['file'] === 1 && $s['start'] === 1);
        $this->assertMatchesRegularExpression('~Remplir un formulaire PDF</a></td>\s*(?:<td>1</td>\s*){3}~', $report->getContent());
    }

    public function test_admin_trials_and_payments_stay_in_billing_but_not_in_tool_statistics(): void
    {
        $this->withoutVite();
        $admin = User::factory()->principalAdmin()->create();
        $this->event('landing');
        $this->actingAs($admin)->post(route('tool-documents.trial'))->assertRedirect();
        $this->assertDatabaseHas('document_trials', ['user_id' => $admin->id, 'source' => null]);
        // Simulate an attributed trial from before filtering was enabled.
        DB::table('document_trials')->where('user_id', $admin->id)->update(['source' => 'landing']);
        Transaction::create(['user_id' => $admin->id, 'amount' => 12.35, 'type' => 'SUBSCRIPTION',
            'status' => 'completed', 'description' => 'Test', 'stripe_session_id' => 'test_admin']);
        $this->get(route('admin.tools', ['outil' => 'landing', 'historique' => 1]))->assertOk()
            ->assertViewHas('summary', fn ($s) => $s['trial'] === 0 && $s['paid'] === 0 && $s['cents'] === 0);
        $this->assertDatabaseHas('transactions', ['user_id' => $admin->id, 'amount' => 12.35]);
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
