<?php

declare(strict_types=1);

namespace App\Actions\Activities\Tables;

use App\Actions\Activities\GetReportingPeriodAction;
use App\Models\CommandEvent;
use App\Models\MailEvent;
use DB;

final class MailGroupsTableAction
{
    public function __construct(
        public GetReportingPeriodAction $datesAction,
    ) {}

    private array $columns = [
        ['key' => 'name', 'label' => 'Mail', 'class' => 'truncate', 'sortable' => true],
        ['key' => 'count', 'label' => 'Count', 'class' => 'text-right w-26', 'type' => 'number', 'sortable' => true],
        ['key' => 'avg_duration', 'label' => 'Avg', 'class' => 'text-right w-32 hidden xl:table-cell', 'type' => 'microseconds', 'sortable' => true],
        ['key' => 'max_duration', 'label' => 'Max', 'class' => 'text-right w-32 hidden 2xl:table-cell', 'type' => 'microseconds', 'sortable' => true],
    ];

    public function handle(?string $sortBy = null, ?string $sortDir = null, ?string $search = null, int $perPage = 10): array
    {
        $sortBy = $sortBy ?? 'name';
        $sortDir = $sortDir ?? 'ASC';

        $query = MailEvent::query()
            ->join('event_groupings', 'mail_events.identifier', '=', 'event_groupings.identifier')
            ->select(
                'mail_events.identifier as identifier',
                'event_groupings.value_1 as name',
                DB::raw('COUNT(mail_events.identifier) as count'),
                DB::raw('CAST(SUM(mail_events.duration) AS UNSIGNED) as total_duration'),
                DB::raw('MAX(mail_events.duration) as max_duration'),
                DB::raw('CEIL(AVG(mail_events.duration)) as avg_duration'),
            )
            ->whereCurrentEnvironment()
            ->betweenAnalyticsDates()
            ->where('event_groupings.type', 'mail');

        if ($search) {
            $query->whereLike('event_groupings.value_1', "%$search%");
        }

        $results = $query
            ->groupBy('mail_events.identifier', 'event_groupings.value_1')
            ->orderBy($sortBy, $sortDir)
            ->paginate($perPage)
            ->withQueryString();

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
