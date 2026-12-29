<?php

namespace Tests\Feature\Admin;

use App\Mail\SecurityAlertMail;
use App\Models\User;
use App\Services\SecurityAlertDelivery;
use App\Support\RobotHistory;
use App\Support\RobotSurge;
use App\Support\SecurityAlerts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class RobotHistoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(Carbon::parse('2026-12-29 08:15:00', 'UTC'));
        Http::preventStrayRequests();
        Mail::fake();
    }

    private function hit(string $at, int $count, ?string $agent = 'other', ?string $origin = null): void
    {
        DB::table('account_security_events')->insert([
            'method' => 'tools', 'action' => 'exploration', 'outcome' => 'visit',
            'agent_key' => $agent, 'hit_count' => $count, 'origin_state' => $origin,
            'public_path' => '/outils', 'occurred_at' => $at,
        ]);
    }

    private function hour(string $at, int $unknown): void
    {
        DB::table('robot_hourly_counts')->insert([
            'hour_utc' => $at, 'named_hits' => 0, 'verified_hits' => 0,
            'mismatch_hits' => 0, 'unknown_hits' => $unknown,
        ]);
    }

    public function test_archive_is_anonymous_replayable_and_counts_every_hit_once_across_local_midnight(): void
    {
        $this->hit('2026-12-28 20:59:59', 6, 'google', 'verified');
        $this->hit('2026-12-28 21:00:00', 10, 'google', 'declared');
        $this->hit('2026-12-28 21:00:00', 5, 'bing', 'unavailable');
        $this->hit('2026-12-28 21:00:00', 3, 'google', 'mismatch');
        $this->hit('2026-12-28 21:00:00', 7);
        foreach (['monitor', 'internal', 'direct', 'traffic', null] as $excluded) {
            $this->hit('2026-12-28 21:01:00', 20, $excluded);
        }
        $this->hit('2026-12-29 08:15:00', 4);
        $this->hit('2026-12-29 08:15:01', 80);
        $this->artisan('security:archive-robots')->assertSuccessful();
        $this->artisan('security:archive-robots')->assertSuccessful();
        $this->assertDatabaseCount('robot_hourly_counts', 47);
        $this->assertEqualsCanonicalizing(['hour_utc', 'named_hits', 'verified_hits', 'unknown_hits', 'mismatch_hits'],
            Schema::getColumnListing('robot_hourly_counts'));
        $this->assertDatabaseHas('robot_hourly_counts', ['hour_utc' => '2026-12-28 21:00:00',
            'named_hits' => 15, 'verified_hits' => 0, 'unknown_hits' => 7, 'mismatch_hits' => 3]);
        $this->assertDatabaseMissing('robot_hourly_counts', ['hour_utc' => '2026-12-29 08:00:00']);
        $period = RobotHistory::make(now('UTC'))['periods'][0];
        $this->assertSame(['named' => 21, 'verified' => 6, 'unknown' => 11, 'mismatch' => 3, 'total' => 35], $period['totals']);
        $this->assertSame([0, 6, 29], array_column($period['columns'], 'total'));
        $this->assertSame(['Partiel', '', 'En cours'], array_column($period['columns'], 'state'));
        $this->hit('2026-12-28 21:45:00', 2);
        RobotHistory::archive(now('UTC'));
        $this->assertSame(13, RobotHistory::make(now('UTC'))['periods'][0]['totals']['unknown']);
    }

    public function test_archive_survives_detail_expiry_and_older_gaps_are_not_zeros(): void
    {
        $this->hit('2026-12-28 12:05:00', 13);
        RobotHistory::archive(now('UTC'));
        $this->travel(5)->days();
        DB::table('account_security_events')->where('occurred_at', '<', now('UTC')->subHours(48))->delete();
        RobotHistory::archive(now('UTC'));
        $period = RobotHistory::make(now('UTC'))['periods'][0];
        $days = collect($period['columns'])->keyBy('iso');
        $this->assertSame(13, $days['2026-12-28']['unknown']);
        $this->assertSame('Indisponible', $days['2026-12-30']['state']);
        $this->assertSame('', $days['2027-01-02']['state']);
        $this->assertSame(0, $days['2027-01-02']['total']);
        $this->assertDatabaseCount('account_security_events', 0);
    }

    public function test_first_incomplete_hour_is_explained_until_the_rolling_journal_catches_up(): void
    {
        $this->actingAs(User::factory()->delegatedAdmin('view_security_activity')->create());
        $this->hit('2026-12-27 08:32:00', 1, 'google');
        $this->hit('2026-12-27 09:00:00', 13);
        RobotHistory::archive(now('UTC'));
        $url = route('admin.security-activity.journal', ['journal' => 'technique', 'activity' => 'robots']);
        $response = $this->get($url)->assertOk()->assertSee('Le suivi commence le 27/12 à 12:00')
            ->assertSee('Partiel (12 h sur 24)')->assertSee('La répartition sur 48 h peut inclure des passages antérieurs');
        $this->assertSame(14, $response->viewData('activityCounts')['robots']);
        $history = $response->viewData('robotHistory');
        $this->assertSame(13, $history['periods'][0]['totals']['total']);

        $this->travelTo(Carbon::parse('2026-12-29 09:00:00', 'UTC'));
        RobotHistory::archive(now('UTC'));
        $next = $this->get($url)->assertOk()->assertSee('Le suivi commence le 27/12 à 12:00')
            ->assertDontSee('La répartition sur 48 h peut inclure des passages antérieurs');
        $this->assertSame(13, $next->viewData('activityCounts')['robots']);
        $this->assertNotSame($history['version'], $next->viewData('robotHistory')['version']);
    }

    public function test_ninety_calendar_days_in_three_periods_and_purge_at_midnight(): void
    {
        $first = now('Indian/Mayotte')->startOfDay()->subDays(89)->utc();
        $this->hour($first->copy()->subHour()->toDateTimeString(), 400);
        $this->hour($first->toDateTimeString(), 2);
        $this->hour($first->copy()->addDays(30)->toDateTimeString(), 3);
        $this->hour($first->copy()->addDays(60)->toDateTimeString(), 4);
        RobotHistory::archive(now('UTC'));
        $periods = RobotHistory::make(now('UTC'))['periods'];
        $this->assertCount(3, $periods);
        $this->assertSame([4, 3, 2], array_column(array_column($periods, 'totals'), 'unknown'));
        $this->assertCount(90, array_unique(array_column(array_merge(...array_column($periods, 'columns')), 'iso')));
        $this->assertDatabaseMissing('robot_hourly_counts', ['unknown_hits' => 400]);
        $this->travelTo(Carbon::parse('2026-12-29 21:00:00', 'UTC'));
        RobotHistory::archive(now('UTC'));
        $this->assertDatabaseMissing('robot_hourly_counts', ['unknown_hits' => 2]);
    }

    public function test_alerts_include_repeated_hits_in_a_short_burst_or_a_sustained_increase_only(): void
    {
        $this->hit('2026-12-29 07:15:00', 11);
        $this->hit('2026-12-29 08:07:00', 19);
        $this->hit('2026-12-29 08:08:00', 800, 'google', 'mismatch');
        $this->hit('2026-12-29 08:08:00', 300, 'monitor');
        $this->hit('2026-12-29 08:16:00', 800);
        $this->assertSame(60, RobotSurge::latest(now('UTC'))['minutes']);
        $this->hit('2026-12-29 08:15:00', 1);
        $latest = SecurityAlerts::recent(now('UTC'))[RobotSurge::KIND];
        $this->assertSame(10, $latest['minutes']);
        $this->assertSame(20, $latest['hits']);
        $this->assertSame([], SecurityAlerts::recent(now('UTC'), 123));
        $this->assertNull(RobotSurge::latest(now('UTC'), now('UTC')->addSecond()));
        $this->travel(49)->hours();
        $this->assertNull(RobotSurge::latest(now('UTC')));
    }

    public function test_reference_ignores_the_surge_and_prevents_false_positives_on_busy_sites(): void
    {
        for ($i = 0; $i < 24; $i++) {
            $this->hour(now('UTC')->startOfHour()->subHours(72 + $i)->toDateTimeString(), 60);
        }
        $this->assertSame([10 => 30, 60 => 180], RobotSurge::limits(now('UTC')));
        $this->hit('2026-12-29 08:05:00', 10);
        $this->hit('2026-12-29 08:15:00', 29);
        $this->assertNull(RobotSurge::latest(now('UTC')));
        $this->hit('2026-12-29 08:15:00', 1);
        $this->assertSame(30, RobotSurge::latest(now('UTC'))['hits']);
    }

    public function test_history_and_alerts_are_available_in_admin_and_update_independently_of_the_ring(): void
    {
        $admin = User::factory()->delegatedAdmin('view_security_activity')->create();
        $this->actingAs($admin);
        $this->hit('2026-12-29 08:12:00', 22);
        $url = route('admin.security-activity');
        $panel = route('admin.security-activity.journal', ['journal' => 'technique', 'activity' => 'robots']);
        $this->get($url)->assertOk()->assertSee(RobotSurge::TITLE)->assertSee('22 passages en 10 min');
        $response = $this->get($panel, ['X-Security-Panel' => '1'])->assertOk()
            ->assertSee('Évolution des robots')->assertSee('Comptage et seuils')->assertSee('Voir les passages');
        $headers = ['X-Security-Panel' => 'robots', 'X-Robot-History' => $response->viewData('robotHistory')['version'],
            'X-Robot-Version' => $response->viewData('distribution')['version']];
        $this->getJson($url, $headers)->assertOk()->assertJsonPath('alertCount', 1)->assertJsonPath('robotHistory', null);
        $this->hour('2026-12-04 10:00:00', 7);
        $this->getJson($url, $headers)->assertOk()->assertJsonPath('robotUpdate', [])
            ->assertJsonPath('robotHistory', fn ($html) => str_contains($html, '04/12') && str_contains($html, 'Indisponible'));
        $this->get($url.'?journal=technique&robot=other')->assertOk()->assertDontSee('Évolution des robots');
        $this->get($url.'?journal=technique&account='.$admin->id)->assertOk()->assertDontSee('Évolution des robots');
        $this->actingAs(User::factory()->delegatedAdmin('view_stats')->create())->get($panel)->assertForbidden();
    }

    public function test_real_delivery_pipeline_rate_limits_robot_email_without_sending_sms_or_suppressing_logins(): void
    {
        config(['admin.principal_admin.email' => 'owner@example.test']);
        $owner = User::factory()->principalAdmin()->create(['email' => 'owner@example.test', 'is_active' => true]);
        $this->hit('2026-12-29 08:14:00', 21);
        $this->artisan('security:deliver-alerts')->assertSuccessful();
        Mail::assertSent(SecurityAlertMail::class, function ($mail) use ($owner) {
            $mail->assertSeeInText('robots non identifiés')->assertDontSeeInText('test confirme')->assertDontSeeInText('tentatives');
            return $mail->kinds === [RobotSurge::KIND] && $mail->hasTo($owner->email);
        });
        $this->travel(35)->minutes();
        $this->hit(now('UTC')->toDateTimeString(), 25);
        SecurityAlertDelivery::run();
        Mail::assertSentCount(1);
        $this->assertSame(0, SecurityAlertDelivery::smsUsed($owner->id));
        DB::table('account_security_events')->insert(array_fill(0, 5, ['user_id' => $owner->id, 'action' => 'login',
            'outcome' => 'invalid', 'method' => 'password', 'occurred_at' => now('UTC')]));
        SecurityAlertDelivery::run();
        Mail::assertSent(SecurityAlertMail::class, fn ($mail) => $mail->kinds === ['account']);
        $this->travel(6)->hours();
        $this->hit(now('UTC')->toDateTimeString(), 24);
        SecurityAlertDelivery::run();
        Mail::assertSentCount(3);
        Http::assertNothingSent();
    }
}
