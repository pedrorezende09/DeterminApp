<?php

namespace Tests\Feature\Concurrency;

use App\Models\Activity;
use App\Models\ActivityExecution;
use App\Models\Category;
use App\Models\User;
use App\Exceptions\ApiException;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

#[Group('mysql-concurrency')]
class ActivityConcurrencyTest extends TestCase
{
    private const TIMEOUT_SECONDS = 10;

    private ?string $runDirectory = null;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('Concorrência real exige MySQL/InnoDB.');
        }

        $this->runDirectory = storage_path('framework/testing/concurrency-'.getmypid().'-'.bin2hex(random_bytes(6)));
        mkdir($this->runDirectory, 0700, true);
        $this->acquireSuiteLock();
    }

    protected function tearDown(): void
    {
        $this->releaseSuiteLock();
        $this->removeRunDirectory();
        DB::disconnect();
        parent::tearDown();
    }

    public function test_only_one_concurrent_completion_creates_an_execution(): void
    {
        [$user, $activity] = $this->createPendingOneTimeActivity();
        $this->commitPreparationAndCloseParentConnection();

        $run = $this->runWorkers(2, function (int $worker) use ($activity, $user): array {
            $this->awaitStartSignal();
            $connection = DB::connection();
            $events = $this->workerContext('complete', $connection);
            try {
                $authenticatedUser = User::query()->findOrFail($user->id);
                $request = Request::create("/api/v1/activities/{$activity->id}/complete", 'PATCH');
                $request->setUserResolver(fn () => $authenticatedUser);
                $response = app(\App\Http\Controllers\Api\V1\ActivityController::class)
                    ->complete($request, (string) $activity->id);
                $events[] = ['event' => 'response', 'status' => $response->getStatusCode()];
                $events[] = ['event' => 'controller_transaction_complete', 'transaction_level' => $connection->transactionLevel()];

                return ['status' => $response->getStatusCode(), 'events' => $events];
            } catch (ApiException $exception) {
                $expected = ['ACTIVITY_NOT_COMPLETABLE'];
                if (!in_array($exception->errorCode->value, $expected, true)) {
                    throw $exception;
                }

                while ($connection->transactionLevel() > 0) {
                    $connection->rollBack();
                }

                $events[] = [
                    'event' => 'expected_rejection',
                    'code' => $exception->errorCode->value,
                    'message' => $exception->getMessage(),
                    'status' => $exception->status,
                    'transaction_level' => $connection->transactionLevel(),
                ];

                return ['status' => $exception->status, 'result' => 'rejected', 'events' => $events];
            } catch (\Throwable $exception) {
                $events[] = ['event' => 'exception', 'message' => $exception->getMessage(), 'transaction_level' => $connection->transactionLevel()];
                if ($connection->transactionLevel() > 0) {
                    while ($connection->transactionLevel() > 0) {
                        $connection->rollBack();
                    }
                }
                throw $exception;
            }
        });

        $this->assertConcurrentStatuses($run['results'], 200, 422);
        $this->assertDifferentConnections($run['results']);
        $this->assertWorkersUsedRepeatableRead($run['results']);
        $rejected = collect($run['results'])->first(fn (array $result) => $result['result'] ?? null === 'rejected');
        $this->assertSame('ACTIVITY_NOT_COMPLETABLE', collect($rejected['events'])->firstWhere('event', 'expected_rejection')['code']);
        $this->assertAllWorkersTransactionLevelZero($run['results']);

        DB::purge();
        DB::reconnect();
        $activity = Activity::query()->findOrFail($activity->id);
        $this->assertSame('completed', $activity->status->value);
        $this->assertNotNull($activity->completed_at);
        $this->assertSame(1, ActivityExecution::query()->where('activity_id', $activity->id)->count());
    }

    /** @test */
    public function test_concurrent_deletions_respect_the_monthly_limit_repeatedly(): void
    {
        for ($iteration = 1; $iteration <= 10; $iteration++) {
            [$user, $activities] = $this->createDeletionFixtures();
            $this->commitPreparationAndCloseParentConnection();
            $executions = collect($activities)->map(fn (Activity $activity) => $activity->executions()->create([
                'executed_at' => Carbon::now('UTC')->subMinutes(5),
            ]));
            $this->commitPreparationAndCloseParentConnection();

            $run = $this->runWorkers(2, function (int $worker) use ($activities, $executions, $user): array {
                $this->awaitStartSignal();
                $connection = DB::connection();
                $events = $this->workerContext('delete', $connection);
                try {
                    $authenticatedUser = User::query()->findOrFail($user->id);
                    $path = "/api/v1/activities/{$activities[$worker]->id}/executions/{$executions[$worker]->id}";
                    $request = Request::create($path, 'DELETE');
                    $request->setUserResolver(fn () => $authenticatedUser);
                    $response = app(\App\Http\Controllers\Api\V1\ActivityExecutionController::class)
                        ->destroy($request, (string) $activities[$worker]->id, (string) $executions[$worker]->id);
                    $events[] = ['event' => 'response', 'status' => $response->getStatusCode(), 'body' => $response->getContent()];
                    $events[] = ['event' => 'controller_transaction_complete', 'transaction_level' => $connection->transactionLevel()];

                    return ['status' => $response->getStatusCode(), 'events' => $events];
                } catch (ApiException $exception) {
                    if ($exception->errorCode->value !== 'EXECUTION_MONTHLY_LIMIT_REACHED') {
                        throw $exception;
                    }

                    while ($connection->transactionLevel() > 0) {
                        $connection->rollBack();
                    }

                    $events[] = [
                        'event' => 'expected_rejection',
                        'code' => $exception->errorCode->value,
                        'message' => $exception->getMessage(),
                        'status' => $exception->status,
                        'transaction_level' => $connection->transactionLevel(),
                    ];

                    return ['status' => $exception->status, 'result' => 'rejected', 'events' => $events];
                } catch (\Throwable $exception) {
                    $events[] = ['event' => 'exception', 'message' => $exception->getMessage(), 'transaction_level' => $connection->transactionLevel()];
                    while ($connection->transactionLevel() > 0) {
                        $connection->rollBack();
                    }
                    throw $exception;
                }
            });

            $this->assertConcurrentStatuses($run['results'], 200, 422);
            $this->assertDifferentConnections($run['results']);
            $this->assertWorkersUsedRepeatableRead($run['results']);
            $rejected = collect($run['results'])->first(fn (array $result) => $result['result'] ?? null === 'rejected');
            $this->assertSame('EXECUTION_MONTHLY_LIMIT_REACHED', collect($rejected['events'])->firstWhere('event', 'expected_rejection')['code']);
            $this->assertAllWorkersTransactionLevelZero($run['results']);
            DB::purge();
            DB::reconnect();

            $deleted = User::query()->findOrFail($user->id)->activityExecutions()
                ->withTrashed()->whereNotNull('activity_executions.deleted_at')->count();
            $this->assertSame(3, $deleted, "Falha na repetição {$iteration}.");
            $this->assertSame(1, ActivityExecution::query()->whereIn('activity_id', collect($activities)->pluck('id'))
                ->whereNull('deleted_at')->count());
        }
    }

    private function createPendingOneTimeActivity(): array
    {
        $user = User::factory()->create(['timezone' => 'UTC']);
        $category = $user->categories()->create(['name' => 'Concorrência', 'is_system' => false, 'is_active' => true]);
        $activity = new Activity;
        $activity->forceFill([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'title' => 'Conclusão concorrente',
            'type' => 'one_time',
            'priority' => 'high',
            'due_date' => Carbon::now('UTC')->addDay()->toDateString(),
            'status' => 'pending',
        ])->save();

        return [$user->fresh(), $activity->fresh()];
    }

    private function createDeletionFixtures(): array
    {
        $user = User::factory()->create(['timezone' => 'UTC']);
        $category = $user->categories()->create(['name' => 'Concorrência', 'is_system' => false, 'is_active' => true]);
        $oldActivities = collect(range(1, 2))->map(fn (int $number) => $this->createFixedActivity($user, $category, "Antiga {$number}"));

        foreach ($oldActivities as $activity) {
            $execution = $activity->executions()->create(['executed_at' => Carbon::now('UTC')->subHour()]);
            $execution->delete();
        }

        $activeActivities = collect(range(1, 2))->map(fn (int $number) => $this->createFixedActivity($user, $category, "Concorrente {$number}"));

        return [$user->fresh(), $activeActivities->map(fn (Activity $activity) => $activity->fresh())->all()];
    }

    private function createFixedActivity(User $user, Category $category, string $title): Activity
    {
        $activity = new Activity;
        $activity->forceFill([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'title' => $title,
            'type' => 'fixed',
            'status' => 'active',
            'ends_at' => Carbon::now($user->timezone)->endOfMonth()->toDateString(),
        ])->save();

        return $activity->fresh();
    }

    private function commitPreparationAndCloseParentConnection(): void
    {
        DB::connection()->commit();
        DB::disconnect();
    }

    private function runWorkers(int $count, callable $worker): array
    {
        $pids = [];
        $files = [];
        for ($number = 0; $number < $count; $number++) {
            $file = "{$this->runDirectory}/worker-{$number}.json";
            $files[$number] = $file;
            $pid = pcntl_fork();
            $this->assertNotSame(-1, $pid);
            if ($pid === 0) {
                $stdoutFile = "{$this->runDirectory}/worker-{$number}.stdout.log";
                $stderrFile = "{$this->runDirectory}/worker-{$number}.stderr.log";
                $result = null;
                try {
                    ob_start();
                    file_put_contents("{$this->runDirectory}/ready-{$number}", 'ready');
                    $result = $worker($number);
                    $stdout = ob_get_clean();
                    file_put_contents($stdoutFile, $stdout ?: '');
                    file_put_contents($stderrFile, '');
                    file_put_contents($file, json_encode([
                        'pid' => getmypid(),
                        'exit_code' => 0,
                        'signal' => null,
                        ...$result,
                    ], JSON_THROW_ON_ERROR));
                    exit(0);
                } catch (ApiException $exception) {
                    if ($exception->errorCode->value !== 'EXECUTION_MONTHLY_LIMIT_REACHED') {
                        throw $exception;
                    }

                    while ($connection->transactionLevel() > 0) {
                        $connection->rollBack();
                    }

                    $events[] = [
                        'event' => 'expected_rejection',
                        'code' => $exception->errorCode->value,
                        'message' => $exception->getMessage(),
                        'status' => $exception->status,
                        'transaction_level' => $connection->transactionLevel(),
                    ];

                    return ['status' => $exception->status, 'result' => 'rejected', 'events' => $events];
                } catch (\Throwable $exception) {
                    $stdout = ob_get_clean();
                    file_put_contents($stdoutFile, $stdout ?: '');
                    file_put_contents($stderrFile, $exception::class."\n".$exception->getMessage()."\n".$exception->getTraceAsString());

                    $diagnostics = [
                        'pid' => getmypid(),
                        'exit_code' => 1,
                        'signal' => null,
                        'error' => [
                            'class' => $exception::class,
                            'message' => $exception->getMessage(),
                            'trace' => $exception->getTraceAsString(),
                        ],
                    ];

                    try {
                        $diagnostics['transaction_level'] = DB::connection()->transactionLevel();
                    } catch (\Throwable $diagnosticException) {
                        $diagnostics['transaction_level_error'] = $diagnosticException->getMessage();
                    }

                    try {
                        $connection = DB::connection();
                        $metadata = $connection->selectOne(
                            'select connection_id() as connection_id, @@transaction_isolation as isolation'
                        );
                        $diagnostics['connection_id'] = $metadata->connection_id;
                        $diagnostics['isolation'] = $metadata->isolation;
                    } catch (\Throwable $diagnosticException) {
                        $diagnostics['connection_metadata_error'] = $diagnosticException->getMessage();
                    }

                    file_put_contents($file, json_encode($diagnostics, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
                    exit(1);
                }
            }
            $pids[$number] = $pid;
        }

        $this->waitForFiles(array_map(fn (int $number) => "{$this->runDirectory}/ready-{$number}", range(0, $count - 1)));
        file_put_contents("{$this->runDirectory}/start", 'start');

        $processStatuses = [];
        foreach ($pids as $number => $pid) {
            pcntl_waitpid($pid, $status);
            $processStatuses[$number] = [
                'pid' => $pid,
                'exit_code' => pcntl_wifexited($status) ? pcntl_wexitstatus($status) : null,
                'signal' => pcntl_wifsignaled($status) ? pcntl_wtermsig($status) : null,
            ];
        }

        $this->waitForFiles($files);
        $results = [];
        foreach ($files as $number => $file) {
            $contents = file_get_contents($file);
            if ($contents === false) {
                $results[$number] = [
                    'pid' => $processStatuses[$number]['pid'],
                    'collection_error' => "Arquivo ausente ou ilegível: {$file}",
                    'process' => $processStatuses[$number],
                ];
                continue;
            }

            try {
                $results[$number] = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
            } catch (\Throwable $exception) {
                $results[$number] = [
                    'pid' => $processStatuses[$number]['pid'],
                    'collection_error' => $exception->getMessage(),
                    'raw_result' => $contents,
                    'process' => $processStatuses[$number],
                ];
            }

            $results[$number]['process'] = $processStatuses[$number];
            $results[$number]['stdout'] = @file_get_contents("{$this->runDirectory}/worker-{$number}.stdout.log") ?: '';
            $results[$number]['stderr'] = @file_get_contents("{$this->runDirectory}/worker-{$number}.stderr.log") ?: '';
        }

        foreach ($results as $result) {
            fwrite(STDERR, "[worker-diagnostic] ".json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE).PHP_EOL);
        }

        foreach ($processStatuses as $status) {
            $this->assertSame(0, $status['exit_code'], json_encode($results, JSON_UNESCAPED_UNICODE));
            $this->assertNull($status['signal'], json_encode($results, JSON_UNESCAPED_UNICODE));
        }

        return ['results' => $results];
    }

    private function awaitStartSignal(): void
    {
        $this->waitForFiles(["{$this->runDirectory}/start"]);
    }

    private function waitForFiles(array $files): void
    {
        $deadline = microtime(true) + self::TIMEOUT_SECONDS;
        foreach ($files as $file) {
            while (!file_exists($file)) {
                if (microtime(true) >= $deadline) {
                    throw new \RuntimeException("Timeout aguardando {$file}");
                }
                usleep(1000);
            }
        }
    }

    private function workerContext(string $operation, $connection): array
    {
        $metadata = $connection->selectOne('select connection_id() as connection_id, @@transaction_isolation as isolation');
        return [
            ['event' => 'transaction_start', 'operation' => $operation, 'pid' => getmypid(), 'connection_id' => $metadata->connection_id, 'isolation' => $metadata->isolation],
        ];
    }

    private function assertConcurrentStatuses(array $results, int $success, int $rejected): void
    {
        $statuses = array_column($results, 'status');
        $this->assertSame(1, count(array_filter($statuses, fn (int $status) => $status === $success)), json_encode($results));
        $this->assertSame(1, count(array_filter($statuses, fn (int $status) => $status === $rejected)), json_encode($results));
    }

    private function assertDifferentConnections(array $results): void
    {
        $connectionIds = collect($results)->pluck('events')->flatten(1)->where('event', 'transaction_start')->pluck('connection_id')->unique();
        $this->assertCount(2, $connectionIds->all());
    }

    private function assertWorkersUsedRepeatableRead(array $results): void
    {
        $isolations = collect($results)->pluck('events')->flatten(1)->where('event', 'transaction_start')->pluck('isolation')->unique()->values()->all();
        $this->assertSame(['REPEATABLE-READ'], $isolations);
    }

    private function assertAllWorkersTransactionLevelZero(array $results): void
    {
        foreach ($results as $result) {
            $events = collect($result['events']);
            $levels = $events->filter(fn (array $event) => array_key_exists('transaction_level', $event))
                ->pluck('transaction_level');
            $this->assertTrue($levels->contains(0), json_encode($result, JSON_UNESCAPED_UNICODE));
        }
    }

    private function acquireSuiteLock(): void
    {
        $lock = storage_path('framework/testing/determinapp-mysql-concurrency.lock');
        $handle = fopen($lock, 'c');
        if ($handle === false || !flock($handle, LOCK_EX | LOCK_NB)) {
            $this->fail('A suíte concorrente já está em execução.');
        }
        $this->suiteLockHandle = $handle;
    }

    private function releaseSuiteLock(): void
    {
        if (isset($this->suiteLockHandle)) {
            flock($this->suiteLockHandle, LOCK_UN);
            fclose($this->suiteLockHandle);
        }
    }

    private function removeRunDirectory(): void
    {
        if ($this->runDirectory === null) {
            return;
        }

        foreach (glob("{$this->runDirectory}/*") ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->runDirectory);
    }

    private $suiteLockHandle;
}
