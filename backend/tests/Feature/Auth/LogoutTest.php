<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

class LogoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_logout_and_revoke_current_token(): void
    {
        [$token] = $this->authenticatedUser();

        $this->withToken($token)
            ->postJson('/api/v1/logout')
            ->assertOk()
            ->assertJsonPath('message', 'Logout realizado com sucesso.');

        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertNull(PersonalAccessToken::findToken($token));
    }

    public function test_protected_routes_reject_missing_and_invalid_tokens(): void
    {
        $this->getJson('/api/v1/user')->assertUnauthorized()->assertJsonPath('code', 'AUTHENTICATION_REQUIRED');
        $this->withToken('token-invalido')->getJson('/api/v1/user')->assertUnauthorized()->assertJsonPath('errors', null);
    }

    public function test_logout_requires_authentication(): void
    {
        $this->postJson('/api/v1/logout')->assertUnauthorized()->assertJsonPath('code', 'AUTHENTICATION_REQUIRED');
    }

    public function test_revoked_token_cannot_access_protected_route(): void
    {
        [$token] = $this->authenticatedUser();
        $this->withToken($token)->postJson('/api/v1/logout')->assertOk();

        $this->assertNull(PersonalAccessToken::findToken($token));
    }
}
