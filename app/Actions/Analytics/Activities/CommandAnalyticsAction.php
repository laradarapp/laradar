<?php

namespace App\Actions\Analytics\Activities;

use App\Models\CommandEvent;

class CommandAnalyticsAction
{
    public function __construct(
        public GenericAnalyticsAction $analyticsAction,
    ) {}

    public function handle(?string $identifier = null, array $filters = []): array
    {
        $aggregations = ['duration' => ['AVG', 'SUM']];
        $aggregations[] = $this->buildCaseStatement('success', 'command_events.exit_code = 0');
        $aggregations[] = $this->buildCaseStatement('failed', 'command_events.exit_code > 0');

        if ($identifier) {
            $filters['identifier'] = $identifier;
        }

        return $this->analyticsAction->handle(
            CommandEvent::class,
            $aggregations,
            $filters,
        );
    }

    public function buildCaseStatement(string $name, string $when): array
    {
        return [
            'case' => [
                'type' => 'SUM',
                'alias' => $name . '_count',
                'conditions' => [
                    ['when' => $when, 'then' => 1],
                ],
                'else' => 0
            ]
        ];
    }
}
