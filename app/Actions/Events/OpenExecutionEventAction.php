<?php

declare(strict_types=1);

namespace App\Actions\Events;

use App\DTOs\Events\ExecutionIdDto;
use App\DTOs\Events\OpenLineDto;
use App\DTOs\Events\WindowDto;
use App\Http\Resources\Events\OpenEventResource;
use App\Services\ClickHouse\ClickHouseException;
use App\Services\ClickHouse\Definitions\OutgoingRequestDefinition;
use App\Services\ClickHouse\Definitions\QueryDefinition;
use App\Services\ClickHouse\EventScope;

/**
 * What an open query or outgoing request of a timeline shows: the event itself, and the figures of its group over a period, as
 * the page of that group has them.
 */
final readonly class OpenExecutionEventAction
{
    public function __construct(
        private FindExecutionEventAction $findEvent,
        private SummariseEventsAction $summarise,
        private QueryDefinition $queries,
        private OutgoingRequestDefinition $outgoingRequests,
    ) {}

    /**
     * A failure to read the event is not caught.
     *
     * @param  ExecutionIdDto|null  $execution  null if nothing can be stored of it
     * @return array{event: array<string, mixed>|null, summary: array<string, int|null>|null} `event` is null if it is not stored
     *                                                                                        (any more), and `summary` then too, or
     *                                                                                        if only the figures are unavailable
     */
    public function __invoke(EventScope $scope, ?ExecutionIdDto $execution, OpenLineDto $line, WindowDto $window): array
    {
        $event = $execution === null ? null : ($this->findEvent)($scope, $execution, $line);

        return $event === null ? ['event' => null, 'summary' => null] : [
            'event' => (new OpenEventResource($event))->resolve(),
            'summary' => $this->summary($scope, $line->kind, $event['group'], $window),
        ];
    }

    /**
     * @return array<string, int|null>|null
     */
    private function summary(EventScope $scope, string $kind, string $group, WindowDto $window): ?array
    {
        try {
            return ($this->summarise)($scope, $kind === 'query' ? $this->queries : $this->outgoingRequests, $window, $group);
        } catch (ClickHouseException $exception) {
            // The event has been read, and is what was asked for.
            report($exception);

            return null;
        }
    }
}
