<?php

namespace App\Actions\Activities\Charts\Dashboard;

use App\Actions\Activities\Charts\ExceptionChartsAction;
use App\Actions\Activities\Charts\JobChartsAction;
use App\Models\Environment;

class ExceptionsChartsAction
{
    private array $chartData;
    private Environment $environment;

    public function __construct(
        ExceptionChartsAction $chartAction
    ) {
        $this->environment = app('current.environment');
        $this->chartData = $chartAction->handle();
    }

    public function handle(): array
    {
        $this->chartData['config'] = [
            [
                'type' => 'warning',
                'data' => 'unhandled_count',
                'text' => 'unhandled exceptions over the last',
                'viewUrl' => route('environment.exceptions', ['environment' => $this->environment->id]),
            ],
            ...$this->chartData['config']
        ];

        return $this->chartData;
    }
}
