<?php

declare(strict_types=1);

namespace App\Actions\Analytics;

use App\Models\EventGrouping;
use DB;

final class SyncEventGroupingsAction
{
    public function handle(): void
    {
        $tables = [
            'request_events' => [
                'type' => 'request',
                'value1' => 'route_methods',
                'value1_default' => 'ANY',
                'value2' => 'route_path',
                'value2_default' => 'Unmatched Routes',
            ],
            'query_events' => [
                'type' => 'query',
                'value1' => 'sql',
                'value2' => 'connection',
            ],
            'command_events' => [
                'type' => 'command',
                'value1' => 'name',
                'value2' => null,
            ],
            'scheduled_task_events' => [
                'type' => 'task',
                'value1' => 'name',
                'value2' => null,
            ],
            'mail_events' => [
                'type' => 'mail',
                'value1' => 'class',
                'value2' => null,
            ],
            'queued_job_events' => [
                'type' => 'jobs',
                'value1' => 'name',
                'value2' => null,
            ],
            'cache_events' => [
                'type' => 'cache',
                'value1' => 'key',
                'value2' => null,
            ],
            'notification_events' => [
                'type' => 'notification',
                'value1' => 'class',
                'value2' => null,
            ],
            'outgoing_request_events' => [
                'type' => 'outgoing_request',
                'value1' => 'host',
                'value2' => null,
            ],
            'user_events' => [
                'type' => 'user',
                'value1' => 'user_id',
                'value2' => null,
            ],
        ];

        foreach ($tables as $table => $options) {
            $data = DB::query()->from($table)
                ->select(['identifier', 'environment_id'])
                ->whereNotExists(function ($query) use ($options, $table): void {
                    $query
                        ->select('identifier')
                        ->from('event_groupings')
                        ->whereColumn('event_groupings.identifier', $table.'.identifier')
                        ->whereColumn(
                            'event_groupings.environment_id',
                            $table.'.environment_id'
                        )
                        ->where('event_groupings.type', $options['type']);
                })
                ->groupBy(['identifier', 'environment_id'])
                ->get()
                ->toArray();

            $this->createGrouping($data, $table, $options);
        }
    }

    private function createGrouping(array $data, string $table, array $options): void
    {
        $columns = ['identifier', 'environment_id'];
        if ($options['value1'] !== null) {
            $columns[] = $options['value1'];
        }
        if ($options['value2'] !== null) {
            $columns[] = $options['value2'];
        }

        foreach ($data as $group) {
            $record = DB::query()->from($table)
                ->select($columns)
                ->where('identifier', $group->identifier)
                ->where('environment_id', $group->environment_id)
                ->limit(1)
                ->first();

            $value1 = $options['value1'];
            $value2 = $options['value2'];
            $this->createEventGrouping(
                $record,
                $options['type'],
                ($value1 !== null && ! empty($record->$value1)) ? $record->$value1 : ($options['value1_default'] ?? null),
                ($value2 !== null && ! empty($record->$value2)) ? $record->$value2 : ($options['value2_default'] ?? null),
            );
        }
    }

    private function createEventGrouping($record, $type, $value1, $value2 = null): void
    {
        EventGrouping::createOrFirst([
            'identifier' => $record->identifier,
            'environment_id' => $record->environment_id,
            'type' => $type,
        ], [
            'value_1' => $value1,
            'value_2' => $value2,
        ]);
    }
}
