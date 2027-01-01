<?php

declare(strict_types=1);

namespace App\Actions\Events;

use App\DTOs\Events\ExecutionIdDto;
use App\DTOs\Events\OpenExceptionDto;
use App\DTOs\Events\OpenLineDto;
use App\DTOs\Events\WindowDto;
use App\Enums\Period;
use App\Http\Resources\Events\ExecutionEventResource;
use App\Http\Resources\Events\ExecutionResource;
use App\Http\Resources\Events\LogLineResource;
use App\Services\ClickHouse\Definitions\UserDefinition;
use App\Services\ClickHouse\EventScope;

/**
 * The props of the page of one execution. The browser asks for what is read from ClickHouse after it has opened the page.
 */
final readonly class BuildExecutionPageAction
{
    public function __construct(
        private DeferFiguresAction $deferFigures,
        private FindExecutionsAction $findExecutions,
        private FindUserNamesAction $findUserNames,
        private FindQueuingExecutionAction $findQueuing,
        private ListExecutionEventsAction $listEvents,
        private FindExceptionAction $findException,
        private FindLogLineAction $findLogLine,
        private OpenExecutionEventAction $openEvent,
    ) {}

    /**
     * @param  Period  $period  of the pages that this one leads to
     * @param  WindowDto  $window  the time that the period covers
     * @return array<string, mixed> `execution` and `timeline` are null when ClickHouse is unavailable. An `execution` without
     *                              a type has no record of its own. `opened` exists only while a line is open
     */
    public function __invoke(
        EventScope $scope,
        string $execution,
        Period $period,
        WindowDto $window,
        OpenExceptionDto|OpenLineDto|null $open = null,
    ): array {
        $id = ExecutionIdDto::from($execution);
        // Both props need it, so the first one to ask reads it.
        $executions = null;
        $find = function () use ($scope, $execution, &$executions): ?array {
            $executions ??= ($this->findExecutions)($scope, [$execution]);

            return $executions[$execution] ?? null;
        };

        return [
            'period' => $period->value,
            'query' => ['open' => $open?->id],
            ...($this->deferFigures)([
                'execution' => fn (): array => (new ExecutionResource(
                    $this->withQueuing($scope, $this->withUserName($scope, $find() ?? ['id' => $execution])),
                ))->resolve(),
                'timeline' => function () use ($scope, $id, $find): array {
                    // Nothing can be stored of an id from another time.
                    $events = $id === null ? ['rows' => [], 'total' => 0] : ($this->listEvents)($scope, $id, $find());

                    return ['rows' => ExecutionEventResource::collection($events['rows'])->resolve(), 'total' => $events['total']];
                },
            ]),
            // In a request of its own, as an open row of the event pages.
            ...($open === null ? [] : ($this->deferFigures)([
                'opened' => fn (): array => ['id' => $open->id, ...match (true) {
                    $open instanceof OpenExceptionDto => ($this->findException)($scope, $open->key, $execution, $open->moment),
                    $open->kind === 'log' => ['line' => $this->logLine($scope, $id, $open)],
                    default => ($this->openEvent)($scope, $id, $open, $window),
                }],
            ], 'opened')),
        ];
    }

    /**
     * @return array<string, mixed>|null null if it is not stored (any more)
     */
    private function logLine(EventScope $scope, ?ExecutionIdDto $id, OpenLineDto $open): ?array
    {
        $line = $id === null ? null : ($this->findLogLine)($scope, $id, $open);

        return $line === null ? null : (new LogLineResource($line))->resolve();
    }

    /**
     * @param  array<string, mixed>  $execution
     * @return array<string, mixed>
     */
    private function withUserName(EventScope $scope, array $execution): array
    {
        $id = $execution['user'] ?? '';

        return $id === '' ? $execution : [
            ...$execution,
            'user' => ($this->findUserNames)($scope, [$id])[$id] ?? $id,
            'user_group' => UserDefinition::hashOf($id),
        ];
    }

    /**
     * @param  array<string, mixed>  $execution
     * @return array<string, mixed>
     */
    private function withQueuing(EventScope $scope, array $execution): array
    {
        return ($execution['type'] ?? null) !== 'job' ? $execution : [
            ...$execution,
            'queued_by' => ($this->findQueuing)($scope, $execution['job_id'], $execution['group'], $execution['moment']),
        ];
    }
}
