<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ActivityExecutionStoreRegressionTest extends TestCase
{
    use RefreshDatabase;

    public function test_store_accepts_iso8601_z_offsets_and_fractional_seconds(): void
    {
        Carbon::setTestNow('2026-12-11T18:00:00Z');
        [$token, $userId] = $this->authenticatedUser();
        $activity = $this->createFixedActivity($userId, $this->categoryId($userId), '2026-12-10', '2026-12-31');

        foreach (['2026-12-10T17:00:00Z', '2026-12-10T14:00:00-03:00', '2026-12-10T18:00:00.123456Z'] as $value) {
            $this->withToken($token)->postJson($this->executionPath($activity), ['executed_at' => $value])
                ->assertCreated();
        }

        $this->assertDatabaseCount('activity_executions', 3);
    }

    public function test_store_rejects_datetime_without_explicit_timezone(): void
    {
        Carbon::setTestNow('2026-12-11T18:00:00Z');
        [$token, $userId] = $this->authenticatedUser();
        $activity = $this->createFixedActivity($userId, $this->categoryId($userId), '2026-12-10', '2026-12-31');

        $this->withToken($token)->postJson($this->executionPath($activity), [
            'executed_at' => '2026-12-10T12:00:00',
        ])->assertUnprocessable()->assertJsonValidationErrors(['executed_at']);
    }

    public function test_store_rejects_future_instant(): void
    {
        Carbon::setTestNow('2026-12-10T12:00:00Z');
        [$token, $userId] = $this->authenticatedUser();
        $activity = $this->createFixedActivity($userId, $this->categoryId($userId));

        $this->withToken($token)->postJson($this->executionPath($activity), [
            'executed_at' => '2026-12-10T12:00:01Z',
        ])->assertUnprocessable()->assertJsonValidationErrors(['executed_at']);
    }

    public function test_store_persists_execution_in_utc(): void
    {
        Carbon::setTestNow('2026-12-11T18:00:00Z');
        [$token, $userId] = $this->authenticatedUser();
        $activity = $this->createFixedActivity($userId, $this->categoryId($userId), '2026-12-10', '2026-12-31');

        $response = $this->withToken($token)->postJson($this->executionPath($activity), [
            'executed_at' => '2026-12-10T09:30:15.123456-03:00',
        ])->assertCreated();

        $this->assertDatabaseHas('activity_executions', [
            'id' => $response->json('data.id'),
            'executed_at' => '2026-12-10 12:30:15',
        ]);
    }

    public function test_calendar_day_is_evaluated_in_users_timezone(): void
    {
        Carbon::setTestNow('2026-12-11T02:00:00Z');
        [$token, $userId] = $this->authenticatedUser();
        User::findOrFail($userId)->update(['timezone' => 'America/Sao_Paulo']);
        $activity = $this->createFixedActivity($userId, $this->categoryId($userId), '2026-12-10', '2026-12-10');

        $this->withToken($token)->postJson($this->executionPath($activity), [
            'executed_at' => '2026-12-11T01:30:00Z',
        ])->assertCreated();
    }

    public function test_creation_and_end_dates_are_inclusive(): void
    {
        Carbon::setTestNow('2026-12-13T18:00:00Z');
        [$token, $userId] = $this->authenticatedUser();
        $activity = $this->createFixedActivity($userId, $this->categoryId($userId), '2026-12-10', '2026-12-12');

        $this->withToken($token)->postJson($this->executionPath($activity), ['executed_at' => '2026-12-10T00:00:00-03:00'])->assertCreated();
        $this->withToken($token)->postJson($this->executionPath($activity), ['executed_at' => '2026-12-12T23:59:59-03:00'])->assertCreated();
        $this->withToken($token)->postJson($this->executionPath($activity), ['executed_at' => '2026-12-13T00:00:00-03:00'])
            ->assertUnprocessable();
    }

    public function test_store_cannot_cross_user_boundary(): void
    {
        Carbon::setTestNow('2026-12-11T18:00:00Z');
        [$token] = $this->authenticatedUser();
        $other = User::factory()->create();
        $activity = $this->createFixedActivity($other->id, $other->categories()->create([
            'name' => 'Outra', 'is_system' => false, 'is_active' => true,
        ])->id);

        $this->withToken($token)->postJson($this->executionPath($activity), [
            'executed_at' => '2026-12-10T12:00:00Z',
        ])->assertNotFound();
    }

    public function test_ended_activity_is_rejected_when_store_is_retried(): void
    {
        [$token, $userId] = $this->authenticatedUser();
        $activity = $this->createFixedActivity($userId, $this->categoryId($userId));
        $activity->update(['status' => 'ended']);

        $this->withToken($token)->postJson($this->executionPath($activity), [
            'executed_at' => '2026-12-10T12:00:00Z',
        ])->assertUnprocessable();
        $this->assertDatabaseCount('activity_executions', 0);
    }

    public function test_failed_validation_does_not_leave_partial_execution(): void
    {
        [$token, $userId] = $this->authenticatedUser();
        $activity = $this->createFixedActivity($userId, $this->categoryId($userId));

        $this->withToken($token)->postJson($this->executionPath($activity), [
            'executed_at' => 'invalid',
        ])->assertUnprocessable();

        $this->assertDatabaseCount('activity_executions', 0);
        $this->assertDatabaseHas('activities', ['id' => $activity->id, 'status' => 'active']);
    }

    private function categoryId(int $userId): int
    {
        return Category::where('user_id', $userId)->firstOrFail()->id;
    }

    private function executionPath(Activity $activity): string
    {
        return "/api/v1/activities/{$activity->id}/executions";
    }

    private function createFixedActivity(int $userId, int $categoryId, ?string $start = null, ?string $end = null): Activity
    {
        $activity = new Activity;
        $activity->forceFill([
            'user_id' => $userId,
            'category_id' => $categoryId,
            'title' => 'Atividade fixa',
            'type' => 'fixed',
            'status' => 'active',
            'ends_at' => $end ?? now()->endOfMonth()->toDateString(),
        ])->save();

        if ($start !== null) {
            $activity->forceFill(['created_at' => Carbon::parse($start)->startOfDay()])->save();
        }

        return $activity->fresh();
    }
}
