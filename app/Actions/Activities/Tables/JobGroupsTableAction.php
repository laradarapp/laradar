<?php

declare(strict_types=1);

namespace App\Actions\Activities\Tables;

use App\Actions\Activities\GetReportingPeriodAction;
use DB;

final class JobGroupsTableAction
{
    private array $columns = [
        ['key' => 'name', 'label' => 'Job', 'class' => 'truncate', 'sortable' => true],
        ['key' => 'queued_count', 'label' => 'Queued', 'class' => 'text-right w-26', 'type' => 'number', 'sortable' => true],
        ['key' => 'processed_count', 'label' => 'Processed', 'class' => 'text-right w-32', 'type' => 'number', 'sortable' => true],
        ['key' => 'released_count', 'label' => 'Released', 'class' => 'text-right w-32', 'type' => 'number', 'sortable' => true],
        ['key' => 'failed_count', 'label' => 'Failed', 'class' => 'text-right w-26', 'type' => 'number', 'sortable' => true],
        ['key' => 'total_count', 'label' => 'Total', 'class' => 'text-right w-26', 'type' => 'number', 'sortable' => true],
        ['key' => 'avg', 'label' => 'Avg', 'class' => 'text-right w-26', 'type' => 'microseconds', 'sortable' => true],
    ];

    public function handle(?string $sortBy = null, ?string $sortDir = null, ?string $search = null, int $perPage = 10): array
    {
        $sortBy ??= 'name';
        $sortDir ??= 'ASC';

        $environmentId = app('current.environment')->id;

        /** @var GetReportingPeriodAction $action */
        $action = app(GetReportingPeriodAction::class);
        [$startDate, $endDate] = $action->handle();

        $query = DB::table(DB::raw("(
            SELECT
                name,
                SUM(queued_count) as queued_count,
                SUM(processed_count) as processed_count,
                SUM(released_count) as released_count,
                SUM(failed_count) as failed_count,
                SUM(total_count) as total_count,
                CASE
                    WHEN SUM(total_count) > 0 THEN SUM(total_duration) / SUM(total_count)
                    ELSE 0
                END as avg
            FROM (
                SELECT
                    eg.value_1 as name,
                    COUNT(DISTINCT qje.job_id) as queued_count,
                    0 as processed_count,
                    0 as released_count,
                    0 as failed_count,
                    0 as total_count,
                    0 as total_duration
                FROM event_groupings eg
                INNER JOIN queued_job_events qje ON eg.identifier = qje.identifier
                WHERE eg.type = 'jobs'
                    AND eg.environment_id = ?
                    AND qje.environment_id = ?
                    AND qje.timestamp BETWEEN ? AND ?
                GROUP BY eg.value_1
                UNION ALL
                SELECT
                    jae.name,
                    0 as queued_count,
                    SUM(CASE WHEN jae.status = 'processed' THEN 1 ELSE 0 END) as processed_count,
                    SUM(CASE WHEN jae.status = 'released' THEN 1 ELSE 0 END) as released_count,
                    SUM(CASE WHEN jae.status = 'failed' THEN 1 ELSE 0 END) as failed_count,
                    COUNT(*) as total_count,
                    SUM(jae.duration) as total_duration
                FROM job_attempt_events jae
                WHERE jae.environment_id = ?
                    AND jae.timestamp BETWEEN ? AND ?
                    AND jae.status IN ('processed', 'released', 'failed')
                GROUP BY jae.name
            ) as all_jobs
            GROUP BY name
        ) as job_stats"))
            ->setBindings([
                $environmentId,
                $environmentId,
                $startDate->timestamp,
                $endDate->timestamp,
                $environmentId,
                $startDate->timestamp,
                $endDate->timestamp,
            ]);

        // Apply search filter
        if ($search !== null && $search !== '' && $search !== '0') {
            $query->where('name', 'LIKE', "%$search%");
        }

        // Apply sorting
        $query->orderBy($sortBy, $sortDir);

        // Paginate results
        $results = $query->paginate($perPage)->withQueryString();

        return [
            'data' => $results,
            'columns' => $this->columns,
            'sort' => [
                'column' => $sortBy,
                'direction' => $sortDir,
            ],
        ];
    }
}
