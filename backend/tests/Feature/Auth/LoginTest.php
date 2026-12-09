<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_login_with_valid_credentials(): void
    {
        $this->registerUser();

        $response = $this->postJson('/api/v1/login', [
            'email' => 'usuario@example.com',
            'password' => 'Senha12345',
        ]);

        $response->assertOk()
            ->assertJsonPath('message', 'Login realizado com sucesso.')
            ->assertJsonStructure(['data' => ['user', 'token']]);

        $this->assertNotEmpty($response->json('data.token'));
    }

    public function test_login_rejects_invalid_credentials(): void
    {
        $this->registerUser();

        $this->postJson('/api/v1/login', [
            'email' => 'usuario@example.com',
            'password' => 'SenhaErrada123',
        ])->assertUnauthorized()
            ->assertJsonPath('code', 'INVALID_CREDENTIALS')
            ->assertJsonPath('message', 'E-mail ou senha inválidos.')
            ->assertJsonPath('errors', null);
    }

    public function test_login_rejects_an_unknown_email_with_generic_message(): void
    {
        $this->postJson('/api/v1/login', [
            'email' => 'desconhecido@example.com',
            'password' => 'Senha12345',
        ])->assertUnauthorized()
            ->assertJsonPath('message', 'E-mail ou senha inválidos.');
    }

    public function test_login_rejects_invalid_email_format(): void
    {
        $this->postJson('/api/v1/login', [
            'email' => 'nao-e-mail',
            'password' => 'Senha12345',
        ])->assertUnprocessable()->assertJsonValidationErrors(['email']);
    }

    public function test_login_token_allows_access_to_protected_route(): void
    {
        $this->registerUser();
        $token = $this->postJson('/api/v1/login', [
            'email' => 'usuario@example.com',
            'password' => 'Senha12345',
        ])->json('data.token');

        $this->withToken($token)->getJson('/api/v1/user')->assertOk();
    }

    public function test_login_requires_email_and_password(): void
    {
        $this->postJson('/api/v1/login', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'password']);
    }
}
