<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CategoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_list_only_own_categories(): void
    {
        [$token, $userId] = $this->authenticatedUser();
        $other = User::factory()->create();
        $other->categories()->create(['name' => 'Privada', 'is_system' => false, 'is_active' => true]);

        $response = $this->withToken($token)->getJson('/api/v1/categories')->assertOk();

        $this->assertCount(10, $response->json('data'));
        $this->assertFalse(collect($response->json('data'))->contains('name', 'Privada'));
    }

    public function test_user_can_create_custom_category_with_controlled_fields(): void
    {
        [$token, $userId] = $this->authenticatedUser();

        $response = $this->withToken($token)->postJson('/api/v1/categories', [
            'name' => 'Projetos',
        ]);

        $response->assertCreated()->assertJsonPath('data.name', 'Projetos');
        $this->assertDatabaseHas('categories', [
            'user_id' => $userId,
            'name' => 'Projetos',
            'is_system' => false,
            'is_active' => true,
        ]);

        $this->withToken($token)->postJson('/api/v1/categories', [
            'name' => 'Categoria Manipulada',
            'is_system' => true,
            'is_active' => false,
            'user_id' => 999,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['user_id', 'is_system', 'is_active']);

        $this->assertDatabaseMissing('categories', [
            'name' => 'Categoria Manipulada',
        ]);
    }

    public function test_custom_category_names_are_unique_per_user(): void
    {
        [$token] = $this->authenticatedUser();
        $this->withToken($token)->postJson('/api/v1/categories', ['name' => 'Projetos'])->assertCreated();

        $this->withToken($token)->postJson('/api/v1/categories', ['name' => 'Projetos'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name']);
    }

    public function test_user_can_rename_custom_category_but_not_system_category(): void
    {
        [$token, $userId] = $this->authenticatedUser();
        $custom = User::findOrFail($userId)->categories()->create(['name' => 'Antigo', 'is_system' => false, 'is_active' => true]);
        $system = Category::where('user_id', $userId)->where('is_system', true)->firstOrFail();

        $this->withToken($token)->patchJson("/api/v1/categories/{$custom->id}", ['name' => 'Novo'])
            ->assertOk();
        $this->assertDatabaseHas('categories', ['id' => $custom->id, 'name' => 'Novo']);

        $this->withToken($token)->patchJson("/api/v1/categories/{$system->id}", ['name' => 'Alterada'])
            ->assertForbidden()->assertJsonPath('code', 'CATEGORY_SYSTEM_PROTECTED');
        $this->assertDatabaseHas('categories', ['id' => $system->id, 'name' => $system->name]);
    }

    public function test_only_system_category_status_can_be_changed(): void
    {
        [$token, $userId] = $this->authenticatedUser();
        $system = Category::where('user_id', $userId)->where('is_system', true)->firstOrFail();
        $custom = User::findOrFail($userId)->categories()->create(['name' => 'Custom', 'is_system' => false, 'is_active' => true]);

        $this->withToken($token)->patchJson("/api/v1/categories/{$system->id}/status", ['is_active' => false])
            ->assertOk();
        $this->assertDatabaseHas('categories', ['id' => $system->id, 'is_active' => false]);

        $this->withToken($token)->patchJson("/api/v1/categories/{$custom->id}/status", ['is_active' => false])
            ->assertForbidden()->assertJsonPath('code', 'CATEGORY_STATUS_CHANGE_NOT_ALLOWED');
    }

    public function test_system_category_can_be_reactivated(): void
    {
        [$token, $userId] = $this->authenticatedUser();
        $category = Category::where('user_id', $userId)->where('is_system', true)->firstOrFail();

        $this->withToken($token)->patchJson("/api/v1/categories/{$category->id}/status", ['is_active' => false])->assertOk();
        $this->withToken($token)->patchJson("/api/v1/categories/{$category->id}/status", ['is_active' => true])->assertOk();
        $this->assertDatabaseHas('categories', ['id' => $category->id, 'is_active' => true]);
    }

    public function test_system_category_cannot_be_deleted(): void
    {
        [$token, $userId] = $this->authenticatedUser();
        $system = Category::where('user_id', $userId)->where('is_system', true)->firstOrFail();
        $target = User::findOrFail($userId)->categories()->create(['name' => 'Destino', 'is_system' => false, 'is_active' => true]);

        $this->withToken($token)->deleteJson("/api/v1/categories/{$system->id}", ['new_category_id' => $target->id])
            ->assertForbidden()->assertJsonPath('code', 'CATEGORY_SYSTEM_PROTECTED');
        $this->assertDatabaseHas('categories', ['id' => $system->id, 'deleted_at' => null]);
    }

    public function test_category_deletion_requires_an_active_destination_owned_by_user(): void
    {
        [$token, $userId] = $this->authenticatedUser();
        $source = User::findOrFail($userId)->categories()->create(['name' => 'Origem', 'is_system' => false, 'is_active' => true]);
        $other = User::factory()->create();
        $foreign = $other->categories()->create(['name' => 'Estranha', 'is_system' => false, 'is_active' => true]);
        $inactive = User::findOrFail($userId)->categories()->create([
            'name' => 'Inativa',
            'is_system' => false,
            'is_active' => false,
        ]);

        $this->withToken($token)->deleteJson("/api/v1/categories/{$source->id}", [
            'new_category_id' => $inactive->id,
        ])->assertUnprocessable()->assertJsonValidationErrors(['new_category_id']);
        $this->withToken($token)->deleteJson("/api/v1/categories/{$source->id}", ['new_category_id' => 99999])
            ->assertUnprocessable()->assertJsonValidationErrors(['new_category_id']);
        $this->withToken($token)->deleteJson("/api/v1/categories/{$source->id}", ['new_category_id' => $foreign->id])
            ->assertUnprocessable()->assertJsonValidationErrors(['new_category_id']);
    }

    public function test_deleted_category_name_can_be_reused(): void
    {
        [$token, $userId] = $this->authenticatedUser();
        $user = User::findOrFail($userId);
        $source = $user->categories()->create(['name' => 'Reutilizável', 'is_system' => false, 'is_active' => true]);
        $target = $user->categories()->create(['name' => 'Destino', 'is_system' => false, 'is_active' => true]);

        $this->withToken($token)->deleteJson("/api/v1/categories/{$source->id}", ['new_category_id' => $target->id])->assertOk();
        $this->withToken($token)->postJson('/api/v1/categories', ['name' => 'Reutilizável'])->assertCreated();
    }

    public function test_category_name_is_required_and_must_be_a_string_within_limit(): void
    {
        [$token] = $this->authenticatedUser();
        $this->withToken($token)->postJson('/api/v1/categories', [])->assertUnprocessable()->assertJsonValidationErrors(['name']);
        $this->withToken($token)->postJson('/api/v1/categories', ['name' => str_repeat('a', 101)])
            ->assertUnprocessable()->assertJsonValidationErrors(['name']);
        $this->withToken($token)->postJson('/api/v1/categories', ['name' => 123])
            ->assertUnprocessable()->assertJsonValidationErrors(['name']);
    }


    public function test_custom_category_is_deleted_and_pending_and_active_activities_reclassified(): void
    {
        [$token, $userId] = $this->authenticatedUser();
        $user = User::findOrFail($userId);

        $source = $user->categories()->create([
            'name' => 'Origem',
            'is_system' => false,
            'is_active' => true,
        ]);

        $target = $user->categories()->create([
            'name' => 'Destino',
            'is_system' => false,
            'is_active' => true,
        ]);

        $pending = new Activity;
        $pending->forceFill([
            'category_id' => $source->id,
            'title' => 'Pendente',
            'type' => 'one_time',
            'priority' => 'low',
            'due_date' => now()->toDateString(),
            'status' => 'pending',
            'user_id' => $userId,
        ]);
        $pending->save();

        $active = new Activity;
        $active->forceFill([
            'category_id' => $source->id,
            'title' => 'Ativa',
            'type' => 'fixed',
            'status' => 'active',
            'ends_at' => now()->endOfMonth()->toDateString(),
            'user_id' => $userId,
        ]);
        $active->save();

        $this->withToken($token)
            ->deleteJson("/api/v1/categories/{$source->id}", [
                'new_category_id' => $target->id,
            ])
            ->assertOk();

        $this->assertSoftDeleted('categories', ['id' => $source->id]);

        $this->assertDatabaseHas('activities', [
            'id' => $pending->id,
            'category_id' => $target->id,
        ]);

        $this->assertDatabaseHas('activities', [
            'id' => $active->id,
            'category_id' => $target->id,
        ]);
    }


    public function test_category_cannot_be_deleted_when_finished_activity_must_be_preserved(): void
    {
        [$token, $userId] = $this->authenticatedUser();
        $user = User::findOrFail($userId);
        $source = $user->categories()->create(['name' => 'Origem', 'is_system' => false, 'is_active' => true]);
        $target = $user->categories()->create(['name' => 'Destino', 'is_system' => false, 'is_active' => true]);
        $activity = new Activity;
        $activity->forceFill([
            'category_id' => $source->id,
            'title' => 'Concluída',
            'type' => 'one_time',
            'priority' => 'low',
            'due_date' => now()->toDateString(),
            'status' => 'completed',
            'completed_at' => now(),
            'user_id' => $userId,
        ]);
        $activity->save();

        $this->withToken($token)->deleteJson("/api/v1/categories/{$source->id}", ['new_category_id' => $target->id])
            ->assertStatus(409);

        $this->assertDatabaseHas('categories', ['id' => $source->id, 'deleted_at' => null]);
    }


    public function test_category_cannot_be_deleted_when_lost_activity_must_be_preserved(): void
    {
        [$token, $userId] = $this->authenticatedUser();
        $user = User::findOrFail($userId);

        $source = $user->categories()->create([
            'name' => 'Origem',
            'is_system' => false,
            'is_active' => true,
        ]);

        $target = $user->categories()->create([
            'name' => 'Destino',
            'is_system' => false,
            'is_active' => true,
        ]);

        $activity = new Activity;
        $activity->forceFill([
            'category_id' => $source->id,
            'title' => 'Perdida',
            'type' => 'one_time',
            'priority' => 'low',
            'due_date' => now()->toDateString(),
            'status' => 'lost',
            'user_id' => $userId,
        ]);
        $activity->save();

        $this->withToken($token)
            ->deleteJson("/api/v1/categories/{$source->id}", [
                'new_category_id' => $target->id,
            ])
            ->assertStatus(409)->assertJsonPath('code', 'CATEGORY_HAS_FINISHED_ACTIVITIES');

        $this->assertDatabaseHas('categories', [
            'id' => $source->id,
            'deleted_at' => null,
        ]);
    }

    public function test_category_cannot_be_deleted_when_ended_activity_must_be_preserved(): void
    {
        [$token, $userId] = $this->authenticatedUser();
        $user = User::findOrFail($userId);

        $source = $user->categories()->create([
            'name' => 'Origem',
            'is_system' => false,
            'is_active' => true,
        ]);

        $target = $user->categories()->create([
            'name' => 'Destino',
            'is_system' => false,
            'is_active' => true,
        ]);

        $activity = new Activity;
        $activity->forceFill([
            'category_id' => $source->id,
            'title' => 'Encerrada',
            'type' => 'fixed',
            'status' => 'ended',
            'ends_at' => now()->toDateString(),
            'user_id' => $userId,
        ]);
        $activity->save();

        $this->withToken($token)
            ->deleteJson("/api/v1/categories/{$source->id}", [
                'new_category_id' => $target->id,
            ])
            ->assertStatus(409);

        $this->assertDatabaseHas('categories', [
            'id' => $source->id,
            'deleted_at' => null,
        ]);
    }


    public function test_user_cannot_update_or_delete_another_users_category(): void
    {
        [$token, $userId] = $this->authenticatedUser();
        $other = User::factory()->create();
        $category = $other->categories()->create(['name' => 'Privada', 'is_system' => false, 'is_active' => true]);
        $destination = User::findOrFail($userId)->categories()->create([
            'name' => 'Destino',
            'is_system' => false,
            'is_active' => true,
        ]);

        $this->withToken($token)->patchJson("/api/v1/categories/{$category->id}", ['name' => 'Invadida'])
            ->assertNotFound();
        $this->withToken($token)->deleteJson("/api/v1/categories/{$category->id}", ['new_category_id' => $destination->id])
            ->assertNotFound();
    }
}
