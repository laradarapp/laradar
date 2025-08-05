<?php

namespace App\Actions\Analytics\Activities;

use App\Models\QueryEvent;
use App\Models\RequestEvent;
use App\Services\EventAnalyticsService;

class RequestAnalyticsAction
{
    public function __construct(
        public GenericAnalyticsAction $analyticsAction,
    ) {}

    public function handle(string $identifier = null, array $filters = []): array
    {
        $statusCodes = [
            "2xx" => "status_code >= 100 AND status_code <= 399",
            "4xx" => "status_code >= 400 AND status_code <= 499",
            "5xx" => "status_code >= 500 AND status_code <= 999"
        ];

        $aggregations = ['duration' => ['AVG', 'MAX', 'SUM']];
        foreach ($statusCodes as $status => $when) {
            $aggregations[] = [
                'case' => [
                    'type' => 'SUM',
                    'alias' => $status . '_count',
                    'conditions' => [
                        ['when' => $when, 'then' => 1],
                    ],
                    'else' => 0
                ]
            ];
        }

        if ($identifier) {
            $filters['identifier'] = $identifier;
        }

        return $this->analyticsAction->handle(
            RequestEvent::class,
            $aggregations,
            $filters
        );
    }
}
