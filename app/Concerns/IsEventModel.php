<?php

declare(strict_types=1);

namespace App\Concerns;

use App\Actions\Activities\GetReportingPeriodAction;
use App\Models\Environment;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;

trait IsEventModel
{
    #[Scope]
    public function whereBetweenAnalyticsDates(Builder $query)
    {
        /** @var GetReportingPeriodAction $action */
        $action = app(GetReportingPeriodAction::class);

        [$startDate, $endDate] = $action->handle();

        return $query->whereBetween(
            $query->qualifyColumn('timestamp'),
            [$startDate->timestamp, $endDate->timestamp]
        );
    }

    #[Scope]
    public function whereCurrentEnvironment(Builder $query)
    {
        /** @var Environment $environment */
        $environment = app('current.environment');

        return $query->where($query->qualifyColumn('environment_id'), $environment->id);
    }
}
