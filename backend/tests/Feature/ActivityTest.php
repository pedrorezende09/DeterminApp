<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Tests\TestCase;

class ActivityTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_create_one_time_activity(): void
    {
        Date::setTestNow('2026-12-01 10:00:00');
        [$token, $userId] = $this->authenticatedUser();
        $category = Category::where('user_id', $userId)->firstOrFail();

        $response = $this->withToken($token)->postJson('/api/v1/activities', [
            'title' => 'Estudar',
            'description' => 'PHPUnit',
            'category_id' => $category->id,
            'type' => 'one_time',
            'priority' => 'high',
            'due_date' => '2026-12-30',
        ]);

        $response->assertCreated()->assertJsonPath('data.status', 'pending');
        $this->assertDatabaseHas('activities', [
            'user_id' => $userId,
            'category_id' => $category->id,
            'status' => 'pending',
            'priority' => 'high',
            'due_date' => '2026-12-30',
        ]);
    }

    public function test_activity_listing_contains_only_authenticated_users_activities(): void
    {
        [$token, $userId] = $this->authenticatedUser();
        $category = Category::where('user_id', $userId)->firstOrFail();
        $owned = $this->createOneTimeActivity($userId, $category->id);
        $other = User::factory()->create();
        $otherCategory = $other->categories()->create(['name' => 'Outra', 'is_system' => false, 'is_active' => true]);
        $foreign = $this->createOneTimeActivity($other->id, $otherCategory->id);

        $response = $this->withToken($token)->getJson('/api/v1/activities')->assertOk();
        $ids = collect($response->json('data'))->pluck('id');

        $this->assertTrue($ids->contains($owned->id));
        $this->assertFalse($ids->contains($foreign->id));
        $this->assertCount(1, $ids);
    }

    public function test_activity_creation_rejects_invalid_title_type_priority_and_date(): void
    {
        [$token, $userId] = $this->authenticatedUser();
        $category = Category::where('user_id', $userId)->firstOrFail();

        $this->withToken($token)->postJson('/api/v1/activities', [
            'title' => str_repeat('a', 151),
            'category_id' => $category->id,
            'type' => 'invalid',
            'priority' => 'invalid',
            'due_date' => 'not-a-date',
        ])->assertUnprocessable()->assertJsonValidationErrors(['title', 'type', 'priority', 'due_date']);
    }

    public function test_activity_creation_rejects_missing_inactive_and_foreign_categories(): void
    {
        [$token, $userId] = $this->authenticatedUser();
        $category = Category::where('user_id', $userId)->firstOrFail();
        $category->update(['is_active' => false]);
        $payload = ['title' => 'Teste', 'type' => 'one_time', 'priority' => 'low', 'due_date' => now()->toDateString()];

        $this->withToken($token)->postJson('/api/v1/activities', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['category_id']);
        $this->withToken($token)->postJson('/api/v1/activities', $payload + ['category_id' => $category->id])
            ->assertUnprocessable()->assertJsonValidationErrors(['category_id']);
        $this->withToken($token)->postJson('/api/v1/activities', $payload + ['category_id' => 99999])
            ->assertUnprocessable()->assertJsonValidationErrors(['category_id']);
        $other = User::factory()->create();
        $foreign = $other->categories()->create(['name' => 'Estranha', 'is_system' => false, 'is_active' => true]);
        $this->withToken($token)->postJson('/api/v1/activities', $payload + ['category_id' => $foreign->id])
            ->assertUnprocessable()->assertJsonValidationErrors(['category_id']);
    }

    public function test_one_time_activity_accepts_today_and_30th_day_but_rejects_31st(): void
    {
        Date::setTestNow('2026-12-01 10:00:00');
        [$token, $userId] = $this->authenticatedUser();
        $category = Category::where('user_id', $userId)->firstOrFail();
        $payload = ['title' => 'Prazo', 'category_id' => $category->id, 'type' => 'one_time', 'priority' => 'low'];

        $this->withToken($token)->postJson('/api/v1/activities', $payload + ['due_date' => '2026-12-01'])->assertCreated();
        $this->withToken($token)->postJson('/api/v1/activities', $payload + ['due_date' => '2026-12-30'])->assertCreated();
        $this->withToken($token)->postJson('/api/v1/activities', $payload + ['due_date' => '2026-12-31'])
            ->assertUnprocessable()->assertJsonValidationErrors(['due_date']);
    }

    public function test_one_time_activity_requires_priority_and_due_date(): void
    {
        [$token, $userId] = $this->authenticatedUser();
        $category = Category::where('user_id', $userId)->firstOrFail();

        $this->withToken($token)->postJson('/api/v1/activities', [
            'title' => 'Incompleta',
            'category_id' => $category->id,
            'type' => 'one_time',
        ])->assertUnprocessable()->assertJsonValidationErrors(['priority', 'due_date']);
    }

    public function test_fixed_activity_starts_active_without_priority_or_due_date(): void
    {
        Date::setTestNow('2026-12-15 10:00:00');
        [$token, $userId] = $this->authenticatedUser();
        $category = Category::where('user_id', $userId)->firstOrFail();

        $response = $this->withToken($token)->postJson('/api/v1/activities', [
            'title' => 'Rotina',
            'category_id' => $category->id,
            'type' => 'fixed',
            'priority' => 'high',
            'due_date' => '2026-12-20',
        ]);

        $response->assertUnprocessable()->assertJsonValidationErrors(['priority', 'due_date']);
        $response = $this->withToken($token)->postJson('/api/v1/activities', [
            'title' => 'Rotina',
            'category_id' => $category->id,
            'type' => 'fixed',
        ]);
        $response->assertCreated()->assertJsonPath('data.status', 'active');
        $this->assertDatabaseHas('activities', ['status' => 'active', 'priority' => null, 'due_date' => null, 'ends_at' => '2026-12-31']);
    }

    public function test_user_can_show_update_category_and_complete_pending_activity(): void
    {
        [$token, $userId] = $this->authenticatedUser();
        $categories = Category::where('user_id', $userId)->take(2)->get();
        $activity = $this->createOneTimeActivity($userId, $categories[0]->id);

        $this->withToken($token)->getJson("/api/v1/activities/{$activity->id}")->assertOk();
        $this->withToken($token)->patchJson("/api/v1/activities/{$activity->id}", [
            'category_id' => $categories[1]->id,
            'description' => 'Atualizada',
        ])->assertOk();
        $this->assertDatabaseHas('activities', ['id' => $activity->id, 'category_id' => $categories[1]->id, 'status' => 'pending']);

        $this->withToken($token)->patchJson("/api/v1/activities/{$activity->id}/complete", [])
            ->assertOk()->assertJsonPath('data.status', 'completed');
        $this->assertDatabaseHas('activities', ['id' => $activity->id, 'status' => 'completed']);
    }

    public function test_completed_activity_cannot_be_completed_again_or_have_category_changed(): void
    {
        [$token, $userId] = $this->authenticatedUser();
        $categories = Category::where('user_id', $userId)->take(2)->get();
        $activity = $this->createOneTimeActivity($userId, $categories[0]->id);
        $activity->forceFill(['status' => 'completed', 'completed_at' => now()])->save();

        $this->withToken($token)->patchJson("/api/v1/activities/{$activity->id}/complete", [])->assertStatus(422);
        $this->withToken($token)->patchJson("/api/v1/activities/{$activity->id}", ['category_id' => $categories[1]->id])
            ->assertUnprocessable()->assertJsonValidationErrors(['category_id']);
    }

    public function test_fixed_activity_cannot_be_completed_as_one_time_activity(): void
    {
        [$token, $userId] = $this->authenticatedUser();
        $category = Category::where('user_id', $userId)->firstOrFail();
        $fixed = new Activity;
        $fixed->forceFill([
            'user_id' => $userId,
            'category_id' => $category->id,
            'title' => 'Fixa',
            'type' => 'fixed',
            'status' => 'active',
            'ends_at' => now()->endOfMonth()->toDateString(),
        ])->save();

        $this->withToken($token)->patchJson("/api/v1/activities/{$fixed->id}/complete", [])
            ->assertStatus(422)->assertJsonPath('code', 'ACTIVITY_NOT_COMPLETABLE');
    }

    public function test_fixed_activity_can_change_category_while_active(): void
    {
        [$token, $userId] = $this->authenticatedUser();
        $categories = Category::where('user_id', $userId)->take(2)->get();
        $fixed = new Activity;
        $fixed->forceFill([
            'user_id' => $userId,
            'category_id' => $categories[0]->id,
            'title' => 'Fixa',
            'type' => 'fixed',
            'status' => 'active',
            'ends_at' => now()->endOfMonth()->toDateString(),
        ])->save();

        $this->withToken($token)->patchJson("/api/v1/activities/{$fixed->id}", ['category_id' => $categories[1]->id])->assertOk();
        $this->assertDatabaseHas('activities', ['id' => $fixed->id, 'category_id' => $categories[1]->id]);
    }

    public function test_user_cannot_access_another_users_activity(): void
    {
        [$token] = $this->authenticatedUser();
        $other = User::factory()->create();
        $category = $other->categories()->create(['name' => 'Outra', 'is_system' => false, 'is_active' => true]);
        $activity = $this->createOneTimeActivity($other->id, $category->id);

        $this->withToken($token)->getJson("/api/v1/activities/{$activity->id}")->assertNotFound();
        $this->withToken($token)->patchJson("/api/v1/activities/{$activity->id}", ['description' => 'Invasão'])->assertNotFound();
    }

    protected function tearDown(): void
    {
        Date::setTestNow();

        parent::tearDown();
    }

    private function createOneTimeActivity(int $userId, int $categoryId): Activity
    {
        $activity = new Activity;
        $activity->forceFill([
            'user_id' => $userId,
            'category_id' => $categoryId,
            'title' => 'Atividade',
            'type' => 'one_time',
            'priority' => 'low',
            'due_date' => now()->toDateString(),
            'status' => 'pending',
        ]);
        $activity->save();

        return $activity;
    }
}
