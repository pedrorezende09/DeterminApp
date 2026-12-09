<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\ActivityExecution;
use App\Models\Category;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ActivityExecutionTest extends TestCase
{
    use RefreshDatabase;

    public function test_activity_can_have_multiple_executions(): void
    {
        [$token, $userId] = $this->authenticatedUser();
        $category = Category::where('user_id', $userId)->firstOrFail();
        $activity = $this->createFixedActivity($userId, $category->id);

        $first = $activity->executions()->create([
            'executed_at' => now()->setTime(8, 0),
        ]);

        $second = $activity->executions()->create([
            'executed_at' => now()->setTime(18, 0),
        ]);

        $this->assertDatabaseCount('activity_executions', 2);
        $this->assertCount(2, $activity->executions);
    }

    public function test_execution_belongs_to_its_activity(): void
    {
        [$token, $userId] = $this->authenticatedUser();
        $category = Category::where('user_id', $userId)->firstOrFail();
        $activity = $this->createFixedActivity($userId, $category->id);

        $execution = $activity->executions()->create([
            'executed_at' => now(),
        ]);

        $this->assertInstanceOf(Activity::class, $execution->activity);
        $this->assertSame($activity->id, $execution->activity->id);
    }

    public function test_soft_deleted_execution_is_not_returned_by_default(): void
    {
        [$token, $userId] = $this->authenticatedUser();
        $category = Category::where('user_id', $userId)->firstOrFail();
        $activity = $this->createFixedActivity($userId, $category->id);

        $execution = $activity->executions()->create([
            'executed_at' => now(),
        ]);

        $execution->delete();

        $this->assertSoftDeleted('activity_executions', [
            'id' => $execution->id,
        ]);

        $this->assertCount(0, $activity->executions);
        $this->assertCount(1, $activity->executions()->withTrashed()->get());
    }

    public function test_user_can_register_execution_for_own_active_fixed_activity(): void
    {
        [$token, $userId] = $this->authenticatedUser();

        $category = Category::where('user_id', $userId)->firstOrFail();

        $activity = $this->createFixedActivity($userId, $category->id);

        $response = $this->withToken($token)->postJson(
            "/api/v1/activities/{$activity->id}/executions",
            [
                'executed_at' => now()->subHours(2)->toIso8601String(),
            ]
        );

        $response->assertCreated()
            ->assertJsonPath('message', 'Execução registrada com sucesso.')
            ->assertJsonStructure([
                'message',
                'data' => [
                    'id',
                    'executed_at',
                    'created_at',
                ],
            ]);

        $this->assertDatabaseCount('activity_executions', 1);
    }

    public function test_user_cannot_register_execution_for_another_users_activity(): void
    {
        [$token, $userId] = $this->authenticatedUser();

        $other = \App\Models\User::factory()->create();

        $otherCategory = $other->categories()->create([
            'name' => 'Outra',
            'is_system' => false,
            'is_active' => true,
        ]);

        $otherActivity = $this->createFixedActivity(
            $other->id,
            $otherCategory->id
        );

        $response = $this->withToken($token)->postJson(
            "/api/v1/activities/{$otherActivity->id}/executions",
            [
                'executed_at' => now()->subHours(2)->toIso8601String(),
            ]
        );

        $response->assertNotFound();

        $this->assertDatabaseCount('activity_executions', 0);
    }

    public function test_user_cannot_register_execution_for_one_time_activity(): void
    {
        [$token, $userId] = $this->authenticatedUser();

        $category = Category::where('user_id', $userId)->firstOrFail();

        $activity = new Activity;

        $activity->forceFill([
            'user_id' => $userId,
            'category_id' => $category->id,
            'title' => 'Atividade pontual',
            'type' => 'one_time',
            'status' => 'pending',
            'priority' => 'medium',
            'due_date' => now()->addDays(5)->toDateString(),
        ])->save();

        $response = $this->withToken($token)->postJson(
            "/api/v1/activities/{$activity->id}/executions",
            [
                'executed_at' => now()->subHours(2)->toIso8601String(),
            ]
        );

        $response->assertUnprocessable()
            ->assertJsonPath('code', 'EXECUTION_ACTIVITY_NOT_ELIGIBLE')
            ->assertJsonPath('errors', null)
            ->assertJsonPath(
                'message',
                'Somente atividades fixas ativas podem receber execuções.'
            );

        $this->assertDatabaseCount('activity_executions', 0);
    }

    public function test_user_cannot_register_execution_for_ended_fixed_activity(): void
    {
        [$token, $userId] = $this->authenticatedUser();

        $category = Category::where('user_id', $userId)->firstOrFail();

        $activity = $this->createFixedActivity($userId, $category->id);

        $activity->status = 'ended';
        $activity->save();

        $response = $this->withToken($token)->postJson(
            "/api/v1/activities/{$activity->id}/executions",
            [
                'executed_at' => now()->subHours(2)->toIso8601String(),
            ]
        );

        $response->assertUnprocessable()
            ->assertJsonPath(
                'message',
                'Somente atividades fixas ativas podem receber execuções.'
            );

        $this->assertDatabaseCount('activity_executions', 0);
    }

    public function test_user_cannot_register_execution_with_future_date(): void
    {
        [$token, $userId] = $this->authenticatedUser();

        $category = Category::where('user_id', $userId)->firstOrFail();

        $activity = $this->createFixedActivity($userId, $category->id);

        $response = $this->withToken($token)->postJson(
            "/api/v1/activities/{$activity->id}/executions",
            [
                'executed_at' => now()->addDay()->format('Y-m-d H:i:s'),
            ]
        );

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['executed_at']);

        $this->assertDatabaseCount('activity_executions', 0);
    }

    public function test_user_cannot_register_execution_before_activity_creation(): void
    {
        [$token, $userId] = $this->authenticatedUser();

        $category = Category::where('user_id', $userId)->firstOrFail();

        $activity = $this->createFixedActivity($userId, $category->id);

        $activity->created_at = now()->addDay()->startOfDay();
        $activity->save();

        $response = $this->withToken($token)->postJson(
            "/api/v1/activities/{$activity->id}/executions",
            [
                'executed_at' => now()->subDay()->toIso8601String(),
            ]
        );

        $response->assertUnprocessable()
            ->assertJsonPath(
                'message',
                'A data da execução deve estar dentro do período de validade da atividade.'
            );

        $this->assertDatabaseCount('activity_executions', 0);
    }

    public function test_user_can_list_own_activity_executions(): void
    {
        [$token, $userId] = $this->authenticatedUser();

        $category = Category::where('user_id', $userId)->firstOrFail();

        $activity = $this->createFixedActivity($userId, $category->id);

        $first = $activity->executions()->create([
            'executed_at' => now()->subHours(3),
        ]);

        $second = $activity->executions()->create([
            'executed_at' => now()->subHour(),
        ]);

        $response = $this->withToken($token)->getJson(
            "/api/v1/activities/{$activity->id}/executions"
        );

        $response->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'id',
                        'executed_at',
                        'created_at',
                    ],
                ],
            ]);

        $this->assertSame(
            $second->id,
            $response->json('data.0.id')
        );

        $this->assertSame(
            $first->id,
            $response->json('data.1.id')
        );
    }

    public function test_user_cannot_see_soft_deleted_executions_in_listing(): void
    {
        [$token, $userId] = $this->authenticatedUser();

        $category = Category::where('user_id', $userId)->firstOrFail();

        $activity = $this->createFixedActivity($userId, $category->id);

        $visibleExecution = $activity->executions()->create([
            'executed_at' => now()->subHours(2),
        ]);

        $deletedExecution = $activity->executions()->create([
            'executed_at' => now()->subHour(),
        ]);

        $deletedExecution->delete();

        $response = $this->withToken($token)->getJson(
            "/api/v1/activities/{$activity->id}/executions"
        );

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $visibleExecution->id);

        $this->assertSoftDeleted('activity_executions', [
            'id' => $deletedExecution->id,
        ]);
    }

    public function test_user_cannot_list_another_users_activity_executions(): void
    {
        [$token, $userId] = $this->authenticatedUser();

        $other = \App\Models\User::factory()->create();

        $category = $other->categories()->create([
            'name' => 'Categoria de teste',
            'is_system' => false,
            'is_active' => true,
        ]);

        $activity = $this->createFixedActivity($other->id, $category->id);

        $activity->executions()->create([
            'executed_at' => now(),
        ]);

        $response = $this->withToken($token)->getJson(
            "/api/v1/activities/{$activity->id}/executions"
        );

        $response->assertNotFound();
    }

    public function test_guest_cannot_list_activity_executions(): void
    {
        $user = \App\Models\User::factory()->create();

        $category = $user->categories()->create([
            'name' => 'Categoria de teste',
            'is_system' => false,
            'is_active' => true,
        ]);

        $activity = $this->createFixedActivity($user->id, $category->id);

        $response = $this->getJson(
            "/api/v1/activities/{$activity->id}/executions"
        );

        $response->assertUnauthorized();
    }

    public function test_user_can_delete_execution_from_own_active_fixed_activity(): void
    {
        [$token, $userId] = $this->authenticatedUser();

        $category = Category::where('user_id', $userId)->firstOrFail();

        $activity = $this->createFixedActivity($userId, $category->id);

        $execution = $activity->executions()->create([
            'executed_at' => now()->subHours(2),
        ]);

        $response = $this->withToken($token)->deleteJson(
            "/api/v1/activities/{$activity->id}/executions/{$execution->id}"
        );

        $response->assertOk()
            ->assertJsonPath('message', 'Execução excluída com sucesso.')
            ->assertJsonPath('limit', 3)
            ->assertJsonPath('used', 1)
            ->assertJsonPath('remaining', 2);

        $this->assertSoftDeleted('activity_executions', [
            'id' => $execution->id,
        ]);
    }

    public function test_user_cannot_exceed_three_monthly_deletions(): void
    {
        [$token, $userId] = $this->authenticatedUser();

        $category = Category::where('user_id', $userId)->firstOrFail();

        $activity = $this->createFixedActivity($userId, $category->id);

        $executions = collect();

        for ($i = 0; $i < 4; $i++) {
            $executions->push(
                $activity->executions()->create([
                    'executed_at' => now()->subHours($i + 1),
                ])
            );
        }

        // Realiza as três primeiras exclusões.
        foreach ($executions->take(3) as $execution) {
            $this->withToken($token)->deleteJson(
                "/api/v1/activities/{$activity->id}/executions/{$execution->id}"
            )->assertOk();
        }

        // A quarta exclusão deve ser bloqueada.
        $response = $this->withToken($token)->deleteJson(
            "/api/v1/activities/{$activity->id}/executions/{$executions[3]->id}"
        );

        $response->assertUnprocessable()
            ->assertJsonPath('code', 'EXECUTION_MONTHLY_LIMIT_REACHED')
            ->assertJsonPath('errors', null)
            ->assertJsonPath('limit', 3)
            ->assertJsonPath('used', 3)
            ->assertJsonPath('remaining', 0);

        // A quarta execução deve continuar ativa.
        $this->assertDatabaseHas('activity_executions', [
            'id' => $executions[3]->id,
            'deleted_at' => null,
        ]);
    }

    public function test_monthly_deletion_limit_is_shared_across_activities(): void
    {
        [$token, $userId] = $this->authenticatedUser();

        $category = Category::where('user_id', $userId)->firstOrFail();

        $activityOne = $this->createFixedActivity($userId, $category->id);
        $activityTwo = $this->createFixedActivity($userId, $category->id);

        $executionsOne = collect();
        $executionsTwo = collect();

        for ($i = 0; $i < 2; $i++) {
            $executionsOne->push(
                $activityOne->executions()->create([
                    'executed_at' => now()->subHours($i + 1),
                ])
            );

            $executionsTwo->push(
                $activityTwo->executions()->create([
                    'executed_at' => now()->subHours($i + 3),
                ])
            );
        }

        // Duas exclusões na primeira atividade.
        foreach ($executionsOne as $execution) {
            $this->withToken($token)->deleteJson(
                "/api/v1/activities/{$activityOne->id}/executions/{$execution->id}"
            )->assertOk();
        }

        // Uma exclusão na segunda atividade.
        $this->withToken($token)->deleteJson(
            "/api/v1/activities/{$activityTwo->id}/executions/{$executionsTwo[0]->id}"
        )->assertOk();

        // A quarta exclusão, mesmo em outra atividade, deve ser bloqueada.
        $response = $this->withToken($token)->deleteJson(
            "/api/v1/activities/{$activityTwo->id}/executions/{$executionsTwo[1]->id}"
        );

        $response->assertUnprocessable()
            ->assertJsonPath('limit', 3)
            ->assertJsonPath('used', 3)
            ->assertJsonPath('remaining', 0);

        $this->assertDatabaseHas('activity_executions', [
            'id' => $executionsTwo[1]->id,
            'deleted_at' => null,
        ]);
    }

    public function test_user_cannot_delete_another_users_execution(): void
    {
        [$token, $userId] = $this->authenticatedUser();

        $other = \App\Models\User::factory()->create();

        $category = $other->categories()->create([
            'name' => 'Categoria de teste',
            'is_system' => false,
            'is_active' => true,
        ]);

        $activity = $this->createFixedActivity($other->id, $category->id);

        $execution = $activity->executions()->create([
            'executed_at' => now()->subHour(),
        ]);

        $response = $this->withToken($token)->deleteJson(
            "/api/v1/activities/{$activity->id}/executions/{$execution->id}"
        );

        $response->assertNotFound();

        $this->assertDatabaseHas('activity_executions', [
            'id' => $execution->id,
            'deleted_at' => null,
        ]);
    }

    public function test_user_cannot_delete_execution_from_ended_activity(): void
    {
        [$token, $userId] = $this->authenticatedUser();

        $category = Category::where('user_id', $userId)->firstOrFail();

        $activity = $this->createFixedActivity($userId, $category->id);

        $activity->forceFill([
            'status' => 'ended',
        ])->save();

        $this->assertDatabaseHas('activities', [
            'id' => $activity->id,
            'status' => 'ended',
        ]);

        $execution = $activity->executions()->create([
            'executed_at' => now()->subHour(),
        ]);

        $response = $this->withToken($token)->deleteJson(
            "/api/v1/activities/{$activity->id}/executions/{$execution->id}"
        );

        $response->assertUnprocessable();

        $this->assertDatabaseHas('activity_executions', [
            'id' => $execution->id,
            'deleted_at' => null,
        ]);
    }

    public function test_user_cannot_delete_nonexistent_execution(): void
    {
        [$token, $userId] = $this->authenticatedUser();

        $category = Category::where('user_id', $userId)->firstOrFail();

        $activity = $this->createFixedActivity($userId, $category->id);

        $response = $this->withToken($token)->deleteJson(
            "/api/v1/activities/{$activity->id}/executions/999999"
        );

        $response->assertNotFound();
    }

    public function test_guest_cannot_delete_activity_execution(): void
    {
        $user = \App\Models\User::factory()->create();

        $category = $user->categories()->create([
            'name' => 'Categoria de teste',
            'is_system' => false,
            'is_active' => true,
        ]);

        $activity = $this->createFixedActivity($user->id, $category->id);

        $execution = $activity->executions()->create([
            'executed_at' => now()->subHour(),
        ]);

        $response = $this->deleteJson(
            "/api/v1/activities/{$activity->id}/executions/{$execution->id}"
        );

        $response->assertUnauthorized();

        $this->assertDatabaseHas('activity_executions', [
            'id' => $execution->id,
            'deleted_at' => null,
        ]);
    }

    public function test_user_cannot_delete_execution_from_completed_one_time_activity(): void
    {
        [$token, $userId] = $this->authenticatedUser();

        $category = Category::where('user_id', $userId)->firstOrFail();

        $activity = $this->createFixedActivity($userId, $category->id);

        $activity->forceFill([
            'type' => 'one_time',
            'status' => 'completed',
        ])->save();

        $execution = $activity->executions()->create([
            'executed_at' => now()->subHour(),
        ]);

        $response = $this->withToken($token)->deleteJson(
            "/api/v1/activities/{$activity->id}/executions/{$execution->id}"
        );

        $response->assertUnprocessable();

        $this->assertDatabaseHas('activity_executions', [
            'id' => $execution->id,
            'deleted_at' => null,
        ]);
    }

    public function test_user_cannot_delete_execution_using_another_activity_id(): void
    {
        [$token, $userId] = $this->authenticatedUser();

        $category = Category::where('user_id', $userId)->firstOrFail();

        $activityOne = $this->createFixedActivity($userId, $category->id);
        $activityTwo = $this->createFixedActivity($userId, $category->id);

        $execution = $activityTwo->executions()->create([
            'executed_at' => now()->subHour(),
        ]);

        $response = $this->withToken($token)->deleteJson(
            "/api/v1/activities/{$activityOne->id}/executions/{$execution->id}"
        );

        $response->assertNotFound();

        $this->assertDatabaseHas('activity_executions', [
            'id' => $execution->id,
            'deleted_at' => null,
        ]);
    }

    public function test_previous_month_deletions_do_not_count_toward_current_month_limit(): void
    {
        [$token, $userId] = $this->authenticatedUser();

        $category = Category::where('user_id', $userId)->firstOrFail();

        $activity = $this->createFixedActivity($userId, $category->id);

        // Simula três exclusões realizadas no mês anterior.
        for ($i = 0; $i < 3; $i++) {
            $oldExecution = $activity->executions()->create([
                'executed_at' => now()->subMonth(),
            ]);

            $oldExecution->forceFill([
                'deleted_at' => now()->subMonth(),
            ])->save();
        }

        // Cria uma execução para excluir no mês atual.
        $execution = $activity->executions()->create([
            'executed_at' => now()->subHour(),
        ]);

        $response = $this->withToken($token)->deleteJson(
            "/api/v1/activities/{$activity->id}/executions/{$execution->id}"
        );

        $response->assertOk()
            ->assertJsonPath('used', 1)
            ->assertJsonPath('remaining', 2);

        $this->assertSoftDeleted('activity_executions', [
            'id' => $execution->id,
        ]);
    }

    public function test_monthly_deletions_are_counted_per_user(): void
    {
        [$token, $userId] = $this->authenticatedUser();

        $category = Category::where('user_id', $userId)->firstOrFail();

        $activity = $this->createFixedActivity($userId, $category->id);

        // Outro usuário realiza três exclusões.
        $other = \App\Models\User::factory()->create();

        $otherCategory = $other->categories()->create([
            'name' => 'Categoria de teste',
            'is_system' => false,
            'is_active' => true,
        ]);

        $otherActivity = $this->createFixedActivity(
            $other->id,
            $otherCategory->id
        );

        for ($i = 0; $i < 3; $i++) {
            $execution = $otherActivity->executions()->create([
                'executed_at' => now()->subHours($i + 1),
            ]);

            $execution->delete();
        }

        // O primeiro usuário ainda deve poder excluir normalmente.
        $execution = $activity->executions()->create([
            'executed_at' => now()->subHour(),
        ]);

        $response = $this->withToken($token)->deleteJson(
            "/api/v1/activities/{$activity->id}/executions/{$execution->id}"
        );

        $response->assertOk()
            ->assertJsonPath('used', 1)
            ->assertJsonPath('remaining', 2);
    }

    public function test_user_cannot_delete_an_execution_twice(): void
    {
        [$token, $userId] = $this->authenticatedUser();

        $category = Category::where('user_id', $userId)->firstOrFail();

        $activity = $this->createFixedActivity($userId, $category->id);

        $execution = $activity->executions()->create([
            'executed_at' => now()->subHours(2),
        ]);

        // Primeira exclusão.
        $this->withToken($token)->deleteJson(
            "/api/v1/activities/{$activity->id}/executions/{$execution->id}"
        )->assertOk();

        // Segunda tentativa deve retornar 404.
        $response = $this->withToken($token)->deleteJson(
            "/api/v1/activities/{$activity->id}/executions/{$execution->id}"
        );

        $response->assertNotFound();

        // A execução continua excluída.
        $this->assertSoftDeleted('activity_executions', [
            'id' => $execution->id,
        ]);

        // A segunda tentativa não deve consumir outra exclusão.
        $anotherExecution = $activity->executions()->create([
            'executed_at' => now()->subHour(),
        ]);

        $anotherResponse = $this->withToken($token)->deleteJson(
            "/api/v1/activities/{$activity->id}/executions/{$anotherExecution->id}"
        );

        $anotherResponse->assertOk()
            ->assertJsonPath('used', 2)
            ->assertJsonPath('remaining', 1);
    }

    public function test_deletion_limit_uses_deletion_date_not_execution_date(): void
    {
        [$token, $userId] = $this->authenticatedUser();

        $category = Category::where('user_id', $userId)->firstOrFail();

        $activity = $this->createFixedActivity($userId, $category->id);

        // A execução aconteceu no mês anterior.
        $execution = $activity->executions()->create([
            'executed_at' => now()->subMonth(),
        ]);

        // A exclusão acontece neste mês.
        $response = $this->withToken($token)->deleteJson(
            "/api/v1/activities/{$activity->id}/executions/{$execution->id}"
        );

        $response->assertOk()
            ->assertJsonPath('used', 1)
            ->assertJsonPath('remaining', 2);

        $this->assertSoftDeleted('activity_executions', [
            'id' => $execution->id,
        ]);
    }

    public function test_monthly_deletion_limit_respects_sao_paulo_timezone(): void
    {
        [$token, $userId] = $this->authenticatedUser();

        $category = Category::where('user_id', $userId)->firstOrFail();

        // 01/12 às 02:30 UTC equivale a 30/11 às 23:30 em São Paulo.
        \Illuminate\Support\Carbon::setTestNow(
            \Illuminate\Support\Carbon::parse('2026-12-01 02:30:00', 'UTC')
        );

        try {
            $activity = $this->createFixedActivity($userId, $category->id);

            // Três exclusões ainda pertencem a novembro em São Paulo.
            for ($i = 0; $i < 3; $i++) {
                $execution = $activity->executions()->create([
                    'executed_at' => now()->subHours($i + 1),
                ]);

                $this->withToken($token)->deleteJson(
                    "/api/v1/activities/{$activity->id}/executions/{$execution->id}"
                )->assertOk();
            }

            // A quarta exclusão deve ser bloqueada.
            $fourthExecution = $activity->executions()->create([
                'executed_at' => now()->subHours(4),
            ]);

            $response = $this->withToken($token)->deleteJson(
                "/api/v1/activities/{$activity->id}/executions/{$fourthExecution->id}"
            );

            $response->assertUnprocessable()
                ->assertJsonPath('used', 3)
                ->assertJsonPath('remaining', 0);
        } finally {
            \Illuminate\Support\Carbon::setTestNow();
        }
    }

    public function test_completing_one_time_activity_creates_execution_automatically(): void
    {
        [$token, $userId] = $this->authenticatedUser();

        $category = Category::where('user_id', $userId)->firstOrFail();

        $activity = new Activity();

        $activity->forceFill([
            'user_id' => $userId,
            'category_id' => $category->id,
            'title' => 'Atividade pontual',
            'type' => 'one_time',
            'status' => 'pending',
            'priority' => 'medium',
            'due_date' => now()->addDays(7)->toDateString(),
        ])->save();

        $response = $this->withToken($token)->patchJson(
            "/api/v1/activities/{$activity->id}/complete"
        );

        $response->assertOk();

        $activity->refresh();

        // Confirma a conclusão da atividade.
        $this->assertEquals('completed', $activity->status->value);
        $this->assertNotNull($activity->completed_at);

        // Confirma a criação automática de uma única execução.
        $executions = $activity->executions()->get();

        $this->assertCount(1, $executions);

        // O horário da execução deve corresponder à conclusão.
        $this->assertTrue(
            $executions->first()->executed_at->equalTo($activity->completed_at)
        );
    }

    public function test_completed_one_time_activity_cannot_be_completed_again(): void
    {
        [$token, $userId] = $this->authenticatedUser();

        $category = Category::where('user_id', $userId)->firstOrFail();

        $activity = new Activity();

        $activity->forceFill([
            'user_id' => $userId,
            'category_id' => $category->id,
            'title' => 'Atividade pontual',
            'type' => 'one_time',
            'status' => 'pending',
            'priority' => 'medium',
            'due_date' => now()->addDays(7)->toDateString(),
        ])->save();

        $url = "/api/v1/activities/{$activity->id}/complete";

        // Primeira conclusão.
        $this->withToken($token)->patchJson($url)
            ->assertOk();

        // Segunda tentativa deve ser rejeitada.
        $this->withToken($token)->patchJson($url)
            ->assertUnprocessable();

        // Deve existir somente uma execução.
        $this->assertCount(1, $activity->executions()->get());
    }

    public function test_activity_completion_is_rolled_back_if_execution_creation_fails(): void
    {
        [$token, $userId] = $this->authenticatedUser();

        $category = Category::where('user_id', $userId)->firstOrFail();

        $activity = new Activity();

        $activity->forceFill([
            'user_id' => $userId,
            'category_id' => $category->id,
            'title' => 'Atividade pontual',
            'type' => 'one_time',
            'status' => 'pending',
            'priority' => 'medium',
            'due_date' => now()->addDays(7)->toDateString(),
        ])->save();

        // Isola os eventos do model para simular uma falha na criação.
        $originalDispatcher = ActivityExecution::getEventDispatcher();

        ActivityExecution::setEventDispatcher(
            new \Illuminate\Events\Dispatcher(app())
        );

        ActivityExecution::creating(function () {
            throw new \RuntimeException('Falha simulada na criação da execução.');
        });

        try {
            $this->withoutExceptionHandling();

            try {
                $this->withToken($token)->patchJson(
                    "/api/v1/activities/{$activity->id}/complete"
                );

                $this->fail('Era esperada uma falha na criação da execução.');
            } catch (\RuntimeException $exception) {
                $this->assertSame(
                    'Falha simulada na criação da execução.',
                    $exception->getMessage()
                );
            }
        } finally {
            ActivityExecution::setEventDispatcher($originalDispatcher);
        }

        // A conclusão também deve ter sido revertida.
        $activity->refresh();

        $this->assertEquals('pending', $activity->status->value);
        $this->assertNull($activity->completed_at);

        // Nenhuma execução deve ter sido persistida.
        $this->assertCount(0, $activity->executions()->get());
    }

    private function createFixedActivity(int $userId, int $categoryId): Activity
    {
        $activity = new Activity;

        $activity->forceFill([
            'user_id' => $userId,
            'category_id' => $categoryId,
            'title' => 'Atividade fixa',
            'type' => 'fixed',
            'status' => 'active',
            'ends_at' => now()->endOfMonth()->toDateString(),
        ])->save();

        return $activity;
    }


    public function test_user_can_access_only_own_activity_executions(): void
    {
        [$token, $userId] = $this->authenticatedUser();

        $category = Category::where('user_id', $userId)->firstOrFail();
        $activity = $this->createFixedActivity($userId, $category->id);

        $ownExecution = $activity->executions()->create([
            'executed_at' => now(),
        ]);

        $other = \App\Models\User::factory()->create();

        $otherCategory = $other->categories()->create([
            'name' => 'Outra',
            'is_system' => false,
            'is_active' => true,
        ]);

        $otherActivity = $this->createFixedActivity(
            $other->id,
            $otherCategory->id
        );

        $otherExecution = $otherActivity->executions()->create([
            'executed_at' => now(),
        ]);

        $user = \App\Models\User::findOrFail($userId);

        $executionIds = $user->activityExecutions()->pluck('activity_executions.id');

        $this->assertTrue($executionIds->contains($ownExecution->id));
        $this->assertFalse($executionIds->contains($otherExecution->id));
        $this->assertCount(1, $executionIds);
    }
}
