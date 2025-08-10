<?php

declare(strict_types=1);

namespace App\Actions\Analytics;

use App\Models\EventGrouping;
use DB;
use Illuminate\Database\Eloquent\Model;
use function PHPUnit\Framework\isNull;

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
                'value3' => null,
            ],
            'query_events' => [
                'type' => 'query',
                'value1' => 'sql',
                'value2' => 'connection',
                'value3' => null,
            ],
            'command_events' => [
                'type' => 'command',
                'value1' => 'name',
                'value2' => null,
                'value3' => null,
            ],
            'scheduled_task_events' => [
                'type' => 'task',
                'value1' => 'name',
                'value2' => null,
                'value3' => null,
            ],
            'mail_events' => [
                'type' => 'mail',
                'value1' => 'class',
                'value2' => null,
                'value3' => null,
            ],
            'queued_job_events' => [
                'type' => 'jobs',
                'value1' => 'name',
                'value2' => null,
                'value3' => null,
            ],
            'cache_events' => [
                'type' => 'cache',
                'value1' => 'key',
                'value2' => null,
                'value3' => null,
            ],
            'notification_events' => [
                'type' => 'notification',
                'value1' => 'class',
                'value2' => null,
                'value3' => null,
            ],
            'outgoing_request_events' => [
                'type' => 'outgoing_request',
                'value1' => 'host',
                'value2' => null,
                'value3' => null,
            ],
            'user_events' => [
                'type' => 'user',
                'value1' => 'user_id',
                'value2' => null,
                'value3' => null,
            ],
            'exception_events' => [
                'type' => 'exception',
                'value1' => 'class',
                'value2' => 'message',
                'value3' => ['file', 'line'],
            ]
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
        $columns = [
            'identifier',
            'environment_id',
            ...$this->extractColumns($options['value1']),
            ...$this->extractColumns($options['value2']),
            ...$this->extractColumns($options['value3']),
        ];

        foreach ($data as $group) {
            $record = DB::query()->from($table)
                ->select($columns)
                ->where('identifier', $group->identifier)
                ->where('environment_id', $group->environment_id)
                ->limit(1)
                ->first();

            $this->createEventGrouping(
                $record,
                $options['type'],
                $this->getValueFromModel($record, $options['value1'], $options['value1_default'] ?? null),
                $this->getValueFromModel($record, $options['value2'], $options['value2_default'] ?? null),
                $this->getValueFromModel($record, $options['value3'], $options['value2_default'] ?? null),
            );
        }
    }

    public function getValueFromModel(mixed $model, null|string|array $attributes, ?string $default): ?string
    {
        $data = [];
        if (is_null($attributes)) {
            $data[] = null;
        }
        else if (is_array($attributes)) {
            foreach ($attributes as $attribute) {
                $data[] = $model->$attribute;
            }
        } else {
            $data[] = $model->$attributes;
        }

        $data = implode(":", $data);
        if (empty($data) && $default !== null) {
            $data = $default;
        } else if (empty($data)) {
            $data = null;
        }

        return $data;

    }

    public function extractColumns($data): array {
        $columns = [];

        if ($data === null) {
            return $columns;
        }

        if (is_array($data)) {
            foreach ($data as $column) {
                $columns[] = $column;
            }
        } else {
            $columns[] = $data;
        }

        return $columns;
    }

    private function createEventGrouping($record, $type, $value1, $value2 = null, $value3 = null): void
    {
        EventGrouping::createOrFirst([
            'identifier' => $record->identifier,
            'environment_id' => $record->environment_id,
            'type' => $type,
        ], [
            'value_1' => $value1,
            'value_2' => $value2,
            'value_3' => $value3,
        ]);
    }
}
