<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegisterTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_register(): void
    {
        $response = $this->postJson('/api/v1/register', [
            'name' => 'Pedro Teste',
            'email' => 'pedro.teste@example.com',
            'password' => 'Senha12345',
            'password_confirmation' => 'Senha12345',
        ]);

        $response->assertCreated();


        $response->assertJsonStructure([
            'message',
            'data' => [
                'user' => [
                    'id',
                    'name',
                    'email',
                ],
                'token',
            ],
        ]);

        $this->assertDatabaseHas('users', [
            'name' => 'Pedro Teste',
            'email' => 'pedro.teste@example.com',
        ]);

        $userId = $response->json('data.user.id');

        $this->assertDatabaseCount('categories', 10);
        $this->assertDatabaseHas('categories', ['user_id' => $userId, 'is_system' => true, 'is_active' => true]);
    }

    public function test_user_cannot_register_with_an_existing_email(): void
    {
        $userData = [
            'name' => 'Pedro Teste',
            'email' => 'pedro.teste@example.com',
            'password' => 'Senha12345',
            'password_confirmation' => 'Senha12345',
        ];

        $this->postJson('/api/v1/register', $userData)
            ->assertCreated();

        $response = $this->postJson('/api/v1/register', $userData);

        $response->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_ERROR')->assertJsonPath('errors.email', fn ($value) => is_array($value));

        $response->assertJsonValidationErrors(['email']);

        $this->assertDatabaseCount('users', 1);
    }

    public function test_user_cannot_register_with_unconfirmed_password(): void
    {
        $response = $this->postJson('/api/v1/register', [
            'name' => 'Pedro Teste',
            'email' => 'pedro.teste@example.com',
            'password' => 'Senha12345',
            'password_confirmation' => 'SenhaDiferente123',
        ]);

        $response->assertUnprocessable();

        $response->assertJsonValidationErrors(['password']);

        $this->assertDatabaseCount('users', 0);
    }

    public function test_user_cannot_register_with_a_weak_password(): void
    {
        $response = $this->postJson('/api/v1/register', [
            'name' => 'Pedro Teste',
            'email' => 'pedro.teste@example.com',
            'password' => '12345678',
            'password_confirmation' => '12345678',
        ]);

        $response->assertUnprocessable();

        $response->assertJsonValidationErrors(['password']);

        $this->assertDatabaseCount('users', 0);
    }

    public function test_user_cannot_register_without_required_fields(): void
    {
        $response = $this->postJson('/api/v1/register', []);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'email', 'password']);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_registration_does_not_allow_internal_fields(): void
    {
        $response = $this->postJson('/api/v1/register', [
            'name' => 'Usuário Teste',
            'email' => 'usuario@example.com',
            'password' => 'Senha12345',
            'password_confirmation' => 'Senha12345',
            'user_id' => 999,
            'is_system' => true,
            'is_active' => false,
        ]);

        $response->assertCreated();
        $this->assertNotSame(999, $response->json('data.user.id'));
        $this->assertDatabaseHas('categories', [
            'user_id' => $response->json('data.user.id'),
            'is_system' => true,
            'is_active' => true,
        ]);
    }

    public function test_user_cannot_register_with_invalid_email(): void
    {
        $this->postJson('/api/v1/register', [
            'name' => 'Pedro Teste',
            'email' => 'nao-e-mail',
            'password' => 'Senha12345',
            'password_confirmation' => 'Senha12345',
        ])->assertUnprocessable()->assertJsonValidationErrors(['email']);
    }

    public function test_registration_respects_field_lengths(): void
    {
        $this->postJson('/api/v1/register', [
            'name' => str_repeat('a', 256),
            'email' => str_repeat('a', 250) . '@example.com',
            'password' => 'Senha12345',
            'password_confirmation' => 'Senha12345',
        ])->assertUnprocessable()->assertJsonValidationErrors(['name', 'email']);
    }
}
