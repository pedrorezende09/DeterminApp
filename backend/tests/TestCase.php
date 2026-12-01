<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function registerUser(array $overrides = []): array
    {
        $data = array_merge([
            'name' => 'Usuário Teste',
            'email' => 'usuario@example.com',
            'password' => 'Senha12345',
            'password_confirmation' => 'Senha12345',
        ], $overrides);

        $response = $this->postJson('/api/v1/register', $data);

        return [
            $response,
            $response->json('data.token'),
            $response->json('data.user.id'),
        ];
    }

    protected function authenticatedUser(array $overrides = []): array
    {
        [$response, $token, $userId] = $this->registerUser($overrides);

        $response->assertCreated();

        return [$token, $userId];
    }
}
