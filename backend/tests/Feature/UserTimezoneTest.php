<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserTimezoneTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_user_receives_sao_paulo_timezone_by_default(): void
    {
        [$token, $userId] = $this->authenticatedUser();
        $user = User::findOrFail($userId);

        $this->assertSame('America/Sao_Paulo', $user->timezone);
        $this->assertDatabaseHas('users', ['id' => $userId, 'timezone' => 'America/Sao_Paulo']);
        $this->withToken($token)->getJson('/api/v1/user')
            ->assertOk()->assertJsonPath('timezone', 'America/Sao_Paulo');
    }

    public function test_registration_persists_a_valid_timezone(): void
    {
        $response = $this->postJson('/api/v1/register', [
            'name' => 'Timezone Teste',
            'email' => 'timezone@example.com',
            'password' => 'Senha12345',
            'password_confirmation' => 'Senha12345',
            'timezone' => 'Asia/Tokyo',
        ])->assertCreated();

        $this->assertDatabaseHas('users', [
            'id' => $response->json('data.user.id'),
            'timezone' => 'Asia/Tokyo',
        ]);
    }

    public function test_registration_uses_sao_paulo_timezone_when_omitted(): void
    {
        $response = $this->postJson('/api/v1/register', [
            'name' => 'Timezone Padrão',
            'email' => 'timezone-padrao@example.com',
            'password' => 'Senha12345',
            'password_confirmation' => 'Senha12345',
        ])->assertCreated();

        $this->assertDatabaseHas('users', [
            'id' => $response->json('data.user.id'),
            'timezone' => 'America/Sao_Paulo',
        ]);
    }

    public function test_registration_rejects_an_invalid_timezone(): void
    {
        $this->postJson('/api/v1/register', [
            'name' => 'Timezone Inválido',
            'email' => 'timezone-invalido@example.com',
            'password' => 'Senha12345',
            'password_confirmation' => 'Senha12345',
            'timezone' => 'Invalid/Timezone',
        ])->assertUnprocessable()->assertJsonValidationErrors(['timezone']);

        $this->assertDatabaseMissing('users', ['email' => 'timezone-invalido@example.com']);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('validTimezones')]
    public function test_authenticated_user_can_update_timezone(string $timezone): void
    {
        [$token, $userId] = $this->authenticatedUser();

        $this->withToken($token)->patchJson('/api/v1/user/timezone', ['timezone' => $timezone])
            ->assertOk()
            ->assertJsonPath('message', 'Fuso horário atualizado com sucesso.')
            ->assertJsonPath('data.timezone', $timezone);

        $this->assertDatabaseHas('users', ['id' => $userId, 'timezone' => $timezone]);
        $this->assertSame($timezone, User::findOrFail($userId)->timezone);
        $this->withToken($token)->getJson('/api/v1/user')->assertJsonPath('timezone', $timezone);
    }

    public function test_updating_to_current_timezone_is_allowed(): void
    {
        [$token] = $this->authenticatedUser();

        $this->withToken($token)->patchJson('/api/v1/user/timezone', ['timezone' => 'America/Sao_Paulo'])
            ->assertOk()->assertJsonPath('data.timezone', 'America/Sao_Paulo');
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('invalidTimezones')]
    public function test_invalid_timezone_is_rejected_without_changing_existing_value(mixed $timezone): void
    {
        [$token, $userId] = $this->authenticatedUser();
        $this->assertSame('America/Sao_Paulo', User::findOrFail($userId)->timezone);

        $payload = $timezone === '__missing__' ? [] : ['timezone' => $timezone];
        $this->withToken($token)->patchJson('/api/v1/user/timezone', $payload)
            ->assertUnprocessable()->assertJsonValidationErrors(['timezone']);

        $this->assertDatabaseHas('users', ['id' => $userId, 'timezone' => 'America/Sao_Paulo']);
    }

    public function test_guest_cannot_update_timezone(): void
    {
        $this->patchJson('/api/v1/user/timezone', ['timezone' => 'UTC'])->assertUnauthorized();
    }

    public function test_user_can_update_only_own_timezone_and_other_user_is_unchanged(): void
    {
        [$token, $userId] = $this->authenticatedUser();
        $other = User::factory()->create(['timezone' => 'Europe/Lisbon']);

        $this->withToken($token)->patchJson('/api/v1/user/timezone', [
            'timezone' => 'Asia/Tokyo',
            'user_id' => $other->id,
        ])->assertOk();

        $this->assertDatabaseHas('users', ['id' => $userId, 'timezone' => 'Asia/Tokyo']);
        $this->assertDatabaseHas('users', ['id' => $other->id, 'timezone' => 'Europe/Lisbon']);
        $this->assertSame($userId, $this->withToken($token)->getJson('/api/v1/user')->json('id'));
    }

    public function test_timezone_is_not_exposed_as_password_or_token_data(): void
    {
        $response = $this->postJson('/api/v1/register', [
            'name' => 'Serialização',
            'email' => 'serializacao@example.com',
            'password' => 'Senha12345',
            'password_confirmation' => 'Senha12345',
        ])->assertCreated();

        $user = $response->json('data.user');
        $this->assertArrayNotHasKey('timezone', $user);
        $this->assertArrayNotHasKey('password', $user);
        $this->assertArrayNotHasKey('token', $user);

        $profile = $this->withToken($response->json('data.token'))->getJson('/api/v1/user');
        $profile->assertOk()->assertJsonPath('timezone', 'America/Sao_Paulo');
        $this->assertArrayNotHasKey('password', $profile->json());
    }

    public function test_authentication_regression_flows_remain_operational(): void
    {
        $this->postJson('/api/v1/register', [
            'name' => 'Regressão',
            'email' => 'regressao@example.com',
            'password' => 'Senha12345',
            'password_confirmation' => 'Senha12345',
        ])->assertCreated();

        $login = $this->postJson('/api/v1/login', [
            'email' => 'regressao@example.com',
            'password' => 'Senha12345',
        ])->assertOk();
        $token = $login->json('data.token');

        $this->withToken($token)->getJson('/api/v1/user')->assertOk();
        $this->withToken($token)->postJson('/api/v1/logout')->assertOk();
    }

    public static function validTimezones(): array
    {
        return [
            ['Europe/Lisbon'],
            ['Asia/Tokyo'],
            ['UTC'],
            ['America/New_York'],
        ];
    }

    public static function invalidTimezones(): array
    {
        return [
            [''],
            [null],
            [123],
            [true],
            [[]],
            [['timezone' => 'UTC']],
            ['Invalid/Timezone'],
            ['not-a-timezone'],
            ['+03:00'],
            ['__missing__'],
        ];
    }
}
