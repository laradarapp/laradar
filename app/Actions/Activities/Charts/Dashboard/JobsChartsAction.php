<?php

namespace App\Actions\Activities\Charts\Dashboard;

use App\Actions\Activities\Charts\JobChartsAction;
use App\Models\Environment;

class JobsChartsAction
{
    private array $chartData;
    private Environment $environment;

    public function __construct(
        JobChartsAction $chartAction
    ) {
        $this->environment = app('current.environment');
        $this->chartData = $chartAction->handle();
    }

    public function handle(): array
    {
        $this->chartData['config'] = [
            [
                'type' => 'warning',
                'data' => 'failed_count',
                'text' => 'failed jobs over the last',
                'viewUrl' => route('environment.jobs', ['environment' => $this->environment->id]),
            ],
            ...$this->chartData['config']
        ];

        return $this->chartData;
    }
}
