<?php

namespace App\Actions\Analytics\Activities;

use App\Models\CacheEvent;
use App\Services\EventAnalyticsService;

class CacheAnalyticsAction
{
    public function __construct(
        public GenericAnalyticsAction $analyticsAction,
    ) {}

    public function handle(array $filters = []): array
    {
        $aggregations = [];
        foreach (["hit", "miss", "delete", "write"] as $case) {
            $aggregations[] = $this->buildCaseStatement('type', $case);
        }

        return $this->analyticsAction->handle(
            CacheEvent::class,
            $aggregations,
            $filters,
        );
    }

    public function buildCaseStatement(string $field, string $value): array
    {
        return [
            'case' => [
                'type' => 'SUM',
                'alias' => $value . '_count',
                'conditions' => [
                    ['when' => "$field = '$value'", 'then' => 1],
                ],
                'else' => 0
            ]
        ];
    }
}
