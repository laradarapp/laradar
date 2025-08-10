<?php

declare(strict_types=1);

namespace App\Actions\Activities\Tables;

use App\Models\ExceptionEvent;
use App\Models\ScheduledTaskEvent;
use Carbon\Carbon;
use DB;
use Lorisleiva\CronTranslator\CronTranslator;

final class TasksTableAction
{
    private array $columns = [
        ['key' => 'name', 'label' => 'Task', 'class' => 'truncate w-full', 'sortable' => true],
        ['key' => 'cron', 'label' => 'Schedule', 'class' => 'text-right truncate w-52', 'sortable' => false],
        ['key' => 'total_count', 'label' => 'Calls', 'class' => 'text-right w-26', 'sortable' => true],
        ['key' => 'avg_duration', 'label' => 'Avg', 'class' => 'text-right w-26', 'type' => 'microseconds', 'sortable' => true],
    ];

    public function handle(?string $sortBy = null, ?string $sortDir = null, ?string $search = null, int $perPage = 10): array
    {
        $sortBy ??= 'name';
        $sortDir ??= 'ASC';

        $query = ScheduledTaskEvent::query()
            ->join('event_groupings', 'scheduled_task_events.identifier', '=', 'event_groupings.identifier')
            ->select(
                'scheduled_task_events.identifier as identifier',
                'event_groupings.value_1 as name',
                DB::raw('COUNT(scheduled_task_events.identifier) as total_count'),
                DB::raw('CEIL(AVG(duration)) as avg_duration'),
            )
            ->whereCurrentEnvironment()
            ->whereBetweenAnalyticsDates()
            ->where('event_groupings.type', 'task');

        if ($search !== null && $search !== '' && $search !== '0') {
            $query->whereLike('event_groupings.value_1', "%$search%");
        }

        $results = $query
            ->groupBy(
                'scheduled_task_events.identifier',
                'event_groupings.value_1'
            )
            ->orderBy($sortBy, $sortDir)
            ->paginate($perPage)
            ->withQueryString();

        $identifiers = $results->pluck('identifier')->toarray();
        if (!empty($identifiers)) {
            $lastCron = SCheduledTaskEvent::query()
                ->whereIn('identifier', $identifiers)
                ->whereCurrentEnvironment()
                ->whereBetweenAnalyticsDates()
                ->select('identifier', 'cron', 'created_at')
                ->orderBy('created_at', 'desc')
                ->get()
                ->groupBy('identifier')
                ->map(function ($group) {
                    return $group->first()->cron;
                });

            $results->through(function ($row) use ($lastCron) {
                $row->cron = $lastCron[$row->identifier] ?? '';
                $row->readableCron = CronTranslator::translate($row->cron);
                return $row;
            });
        }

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
