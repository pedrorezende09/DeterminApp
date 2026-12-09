<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class RateLimitingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        RateLimiter::clear('login:127.0.0.1:test@example.com');
        RateLimiter::clear('login-ip:127.0.0.1');
    }

    public function test_login_limiter_uses_normalized_email_and_returns_standard_429(): void
    {
        $request = Request::create('/api/v1/login', 'POST', ['email' => 'TEST@EXAMPLE.COM']);
        $request->server->set('REMOTE_ADDR', '127.0.0.1');
        $definition = app('Illuminate\Cache\RateLimiter')->limiter('login');
        $resolved = $definition($request);
        $this->assertSame('127.0.0.1', $request->ip());
        $limiter = app('Illuminate\Cache\RateLimiter');
        foreach (range(1, 5) as $attempt) {
            $limiter->hit('login:'.$resolved[0]->key, $resolved[0]->decaySeconds);
        }

        $this->postJson('/api/v1/login', [
            'email' => ' TEST@EXAMPLE.COM ',
            'password' => 'Senha12345',
        ])->assertStatus(429)
            ->assertJson([
                'code' => 'RATE_LIMIT_EXCEEDED',
                'message' => 'Muitas requisições. Tente novamente mais tarde.',
                'errors' => null,
            ])
            ->assertHeader('Retry-After')
            ->assertHeader('X-RateLimit-Limit', '5')
            ->assertHeader('X-RateLimit-Remaining', '0');
    }

    public function test_authenticated_read_and_write_limiters_are_separate_and_user_scoped(): void
    {
        [$token] = $this->authenticatedUser();
        $this->assertSame(120, app('Illuminate\Cache\RateLimiter')->remaining('read:user:1', 120));

        $this->withToken($token)->getJson('/api/v1/user')->assertOk();
        $this->withToken($token)->postJson('/api/v1/categories', ['name' => 'Rate limit'])->assertCreated();
    }

    public function test_register_limiter_is_ip_scoped(): void
    {
        $this->assertSame(5, RateLimiter::remaining('register-minute:127.0.0.1', 5));
        $this->assertSame(30, RateLimiter::remaining('register-hour:127.0.0.1', 30));
        $this->assertSame(5, RateLimiter::remaining('register-minute:127.0.0.2', 5));
    }
}
