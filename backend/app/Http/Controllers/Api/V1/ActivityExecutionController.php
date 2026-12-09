<?php

namespace App\Http\Controllers\Api\V1;

use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreActivityExecutionRequest;
use App\Http\Resources\ActivityExecutionResource;
use App\Enums\ActivityStatus;
use App\Enums\ActivityType;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use App\Exceptions\ApiException;
use App\Support\ApiErrorCode;

class ActivityExecutionController extends Controller
{
    public function store(StoreActivityExecutionRequest $request, string $id)
    {
        $user = $request->user();
        $timezone = $user->timezone;

        // Interpreta o instante recebido e normaliza para UTC.
        $executedAt = Carbon::parse(
            $request->validated()['executed_at']
        )->utc();

        return DB::transaction(function () use (
            $user,
            $id,
            $timezone,
            $executedAt
        ) {

            // Bloqueia a atividade durante a operação.
            $activity = $user->activities()
                ->lockForUpdate()
                ->findOrFail($id);

            // Somente atividades fixas ativas recebem execuções.
            if (
                $activity->type !== ActivityType::Fixed ||
                $activity->status !== ActivityStatus::Active
            ) {
                throw new ApiException(ApiErrorCode::ExecutionActivityNotEligible, 'Somente atividades fixas ativas podem receber execuções.', 422);
            }

            // Converte o instante UTC para o calendário local do usuário.
            $executionDate = $executedAt->copy()
                ->setTimezone($timezone)
                ->toDateString();

            // A criação é um instante UTC convertido para a data local.
            $activityStartDate = $activity->created_at
                ->copy()
                ->setTimezone($timezone)
                ->toDateString();

            // ends_at é uma data de calendário local, não um instante UTC.
            $activityEndDate = $activity->ends_at;

            // Verifica se a execução ocorreu dentro da validade.
            if (
                $executionDate < $activityStartDate ||
                $executionDate > $activityEndDate
            ) {
                throw new ApiException(ApiErrorCode::ExecutionOutsideActivityPeriod, 'A data da execução deve estar dentro do período de validade da atividade.', 422);
            }

            // Registra o instante normalizado em UTC.
            $execution = $activity->executions()->create([
                'executed_at' => $executedAt,
            ]);

            return response()->json([
                'message' => 'Execução registrada com sucesso.',
                'data' => new ActivityExecutionResource($execution),
            ], 201);
        });
    }

    public function index(Request $request, string $id)
    {
        $activity = $request->user()
            ->activities()
            ->findOrFail($id);

        $executions = $activity->executions()
            ->orderByDesc('executed_at')
            ->get();

        return ActivityExecutionResource::collection($executions);
    }

    public function destroy(Request $request, string $id, string $executionId)
    {
        return DB::transaction(function () use ($request, $id, $executionId) {

            // Bloqueia o usuário para evitar exclusões simultâneas.
            $user = User::query()
                ->whereKey($request->user()->id)
                ->lockForUpdate()
                ->firstOrFail();

            // Localiza uma atividade pertencente ao usuário.
            $activity = $user->activities()
                ->lockForUpdate()
                ->findOrFail($id);

            // Somente atividades fixas e ativas permitem exclusões.
            if (
                $activity->type !== ActivityType::Fixed ||
                $activity->status !== ActivityStatus::Active
            ) {
                throw new ApiException(ApiErrorCode::ExecutionDeleteNotAllowed, 'Somente atividades fixas ativas permitem excluir execuções.', 422);
            }

            // Localiza a execução dentro da atividade informada.
            $execution = $activity->executions()
                ->lockForUpdate()
                ->findOrFail($executionId);

            // Define o período do mês civil no fuso do usuário.
            $timezone = $user->timezone;

            $monthStartLocal = Carbon::now($timezone)
                ->startOfMonth();

            $nextMonthLocal = $monthStartLocal->copy()
                ->addMonth();

            // Converte os limites para UTC antes de consultar o banco.
            $monthStart = $monthStartLocal->copy()->utc();
            $nextMonth = $nextMonthLocal->copy()->utc();

            // Conta todas as exclusões do usuário neste mês.
            // withTrashed() inclui os registros já excluídos.
            $deletionsUsed = $user->activityExecutions()
                ->withTrashed()
                ->whereNotNull('activity_executions.deleted_at')
                ->where('activity_executions.deleted_at', '>=', $monthStart)
                ->where('activity_executions.deleted_at', '<', $nextMonth)
                ->count();

            // Impede ultrapassar o limite mensal.
            if ($deletionsUsed >= 3) {
                throw new ApiException(
                    ApiErrorCode::ExecutionMonthlyLimitReached,
                    'Você atingiu o limite de 3 exclusões neste mês.',
                    422,
                    null,
                    ['limit' => 3, 'used' => $deletionsUsed, 'remaining' => 0]
                );
            }

            // Exclusão lógica.
            $execution->delete();

            $remaining = 3 - ($deletionsUsed + 1);

            return response()->json([
                'message' => 'Execução excluída com sucesso.',
                'limit' => 3,
                'used' => $deletionsUsed + 1,
                'remaining' => $remaining,
            ]);
        });
    }
}
