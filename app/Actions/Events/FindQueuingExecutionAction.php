<?php

declare(strict_types=1);

namespace App\Actions\Events;

use App\DTOs\Events\ExecutionIdDto;
use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\EventScope;
use Illuminate\Support\Str;

/**
 * Finds the execution that queued the job of an attempt. A ClickHouse failure is not caught.
 */
final readonly class FindQueuingExecutionAction
{
    private const int DAY = 86_400;

    /**
     * The service adds the environment, which makes this the whole primary key.
     */
    private const string CONDITION = 'AND r.group_hash = {group:String} AND r.job_id = {job:String} '
        ."AND r.timestamp >= {from:DateTime('UTC')} AND r.timestamp < {until:DateTime('UTC')}";

    public function __construct(private ClickHouse $clickHouse, private FindExecutionsAction $findExecutions) {}

    /**
     * @param  string  $group  the hash of the class and queue, which the queued job has as well
     * @param  int  $moment  of the attempt, in microseconds since the epoch
     * @return array{id: string, type: string|null, name: string|null}|null null if no queued job is stored, or its id leads
     *                                                                      nowhere. The type and name are null if the execution
     *                                                                      has no record of its own
     */
    public function __invoke(EventScope $scope, string $jobId, string $group, int $moment): ?array
    {
        // An empty id would match every job without one.
        if (! Str::isUuid($jobId)) {
            return null;
        }

        $second = intdiv($moment, 1_000_000);

        $rows = $this->clickHouse->select(
            $scope,
            'queued_job_events AS r',
            ['r.execution_id AS execution'],
            self::CONDITION.' ORDER BY r.timestamp LIMIT 1',
            [
                'group' => $group,
                'job' => $jobId,
                'from' => $second - FindJobAttemptsAction::DAYS * self::DAY,
                // Clocks can disagree.
                'until' => $second + self::DAY,
            ],
        );

        $id = ExecutionIdDto::from($rows[0]['execution'] ?? '')?->id;

        if ($id === null) {
            return null;
        }

        $execution = ($this->findExecutions)($scope, [$id])[$id] ?? null;

        return ['id' => $id, 'type' => $execution['type'] ?? null, 'name' => $execution['name'] ?? null];
    }
}
