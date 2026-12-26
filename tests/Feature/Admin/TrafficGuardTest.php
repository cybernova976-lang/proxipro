<?php

namespace Tests\Feature\Admin;

use App\Http\Middleware\TrafficGuard;
use App\Mail\PrincipalNoticeMail;
use App\Models\User;
use App\Services\SecurityAlertDelivery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Tests\TestCase;

final class TrafficGuardTest extends TestCase
{
    use RefreshDatabase;

    public function test_bounded_buckets_expire_and_do_not_create_sessions_or_send_a_notice_for_each_drop(): void
    {
        $this->freezeTime();
        $original = storage_path();
        $root = storage_path('framework/testing/'.Str::uuid());
        File::ensureDirectoryExists($root.'/framework/cache');
        $this->app->useStoragePath($root);
        config(['admin.guard_traffic' => true, 'admin.railway_edge' => true, 'admin.principal_admin.email' => 'owner@example.test']);
        User::factory()->principalAdmin()->create(['is_active' => true]);
        Mail::fake();
        $guard = new TrafficGuard;
        // Synthetic in-memory requests, never submitted to a web server.
        $call = function ($url = '/login', $ip = '192.0.2.1', $method = 'POST') use ($guard) {
            $input = Request::create($url, $method, [], [], [], ['HTTP_X_REAL_IP' => $ip, 'HTTP_ACCEPT' => 'application/json']);
            $response = $guard->handle($input, fn () => response('', 204));
            $this->assertFalse($input->hasSession());

            return $response;
        };
        try {
            for ($n = 1; $n <= 61; $n++) {
                $this->assertSame($n <= 30 ? 204 : 429, $call()->getStatusCode());
            }
            $this->assertTrue($call()->headers->has('Retry-After'));
            $this->assertSame(204, $call('/login', '192.0.2.2')->getStatusCode());
            $this->assertSame(204, $call('/login', '192.0.2.1', 'GET')->getStatusCode());
            $this->assertSame(404, $call('/.env')->getStatusCode());
            for ($n = 0; $n < 241; $n++) {
                $response = $call('/outils', '2001:db8::'.dechex($n), 'GET');
            }
            $this->assertSame(429, $response->getStatusCode());
            $this->assertSame(204, $call('/up', '2001:db8::1', 'GET')->getStatusCode());
            $this->travel(31)->seconds();
            $this->assertSame(204, $call()->getStatusCode());
            SecurityAlertDelivery::run();
            SecurityAlertDelivery::run();
            Mail::assertSent(PrincipalNoticeMail::class, 1);
            $this->assertDatabaseHas('principal_notices', ['event' => 'attack']);
        } finally {
            $this->app->useStoragePath($original);
            File::deleteDirectory($root);
        }
    }

    public function test_temporary_limits_per_account_and_per_network_source_use_the_shared_limiter(): void
    {
        $this->freezeTime();
        config(['admin.railway_edge' => true]);
        $member = User::factory()->create(['is_active' => true]);
        $key = 'auth:account:'.hash_hmac('sha256', strtolower($member->email), config('app.key'));
        $source = 'auth:source:'.hash_hmac('sha256', '192.0.2.1', config('app.key'));
        $this->withHeader('X-Real-IP', '192.0.2.1');
        $this->postJson('/login', ['email' => $member->email, 'password' => 'incorrect'])->assertUnprocessable();
        $this->assertSame(1, RateLimiter::attempts($key));
        $this->assertSame(1, RateLimiter::attempts($source));
        RateLimiter::increment($key, 120, 11);
        $this->withHeader('X-Real-IP', '192.0.2.2')->postJson('/login', ['email' => strtoupper($member->email), 'password' => 'password'])
            ->assertStatus(429);
        $this->assertGuest();
        RateLimiter::clear($key);
        RateLimiter::increment($source, 120, 23);
        $this->withHeader('X-Real-IP', '192.0.2.1')->postJson('/login', ['email' => $member->email, 'password' => 'password'])
            ->assertStatus(429);
        $this->assertGuest();
        $this->travel(121)->seconds();
        $this->post('/login', ['email' => $member->email, 'password' => 'password'])->assertRedirect();
        $this->assertAuthenticatedAs($member);
    }
}
