<?php

declare(strict_types=1);

namespace App\Actions\Activities\Tables;

use App\Models\CacheEvent;
use App\Models\LogEvent;
use Carbon\Carbon;
use DB;
use Str;

final class LogsTableAction
{
    private array $columns = [
        ['key' => 'date', 'label' => 'Date', 'class' => 'w-50 font-mono text-xs align-top', 'type' => 'datetime', 'sortable' => true],
        ['key' => 'source', 'label' => 'Source', 'class' => 'w-48 align-top overflow-x-hidden text-ellipsis nowrap ', 'sortable' => true],
        ['key' => 'logLevel', 'label' => 'Level', 'class' => 'w-26 align-top', 'sortable' => true],
        ['key' => 'message', 'label' => 'Message', 'class' => 'text-xs', 'sortable' => false],
    ];

    public function handle(?string $sortBy = null, ?string $sortDir = null, ?string $search = null, int $perPage = 10): array
    {
        $sortBy ??= 'date';
        $sortDir ??= 'DESC';

        $query = LogEvent::query()
            ->select([
                'timestamp as date',
                'level as logLevel',
                'execution_source as source',
                'execution_id as source_id',
                'execution_preview as source_preview',
                'message'
            ])
            ->whereCurrentEnvironment()
            ->whereBetweenAnalyticsDates();

        if ($search !== null && $search !== '' && $search !== '0') {
            $query->whereLike('message', "%$search%");
        }

        $results = $query
            ->orderBy($sortBy, $sortDir)
            ->paginate($perPage)
            ->withQueryString()
            ->through(function ($item) {
                $item->date = Carbon::createFromTimestamp($item->date)->toIso8601String();
                $item->message = Str::limit($item->message, 500);
                return $item;
            });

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
