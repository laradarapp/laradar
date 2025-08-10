<?php

namespace App\Actions\Activities\Charts\Dashboard;

use App\Actions\Activities\Charts\RequestChartsAction;
use App\Models\Environment;

class ActivityChartsAction
{
    private array $chartData;
    private Environment $environment;

    public function __construct(
        RequestChartsAction $chartAction
    ) {
        $this->environment = app('current.environment');
        $this->chartData = $chartAction->handle();
    }

    public function handle(): array
    {
        $this->chartData['config'] = [
            [
                'type' => 'warning',
                'data' => '5xx_count',
                'text' => 'server errors over the last',
                'viewUrl' => route('environment.requests', ['environment' => $this->environment->id]),
            ],
            ...$this->chartData['config']
        ];

        return $this->chartData;
    }
}
