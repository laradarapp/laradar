<?php

namespace App\Services;

use App\Actions\Activities\GetReportingPeriodAction;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class EventAnalyticsService
{
    public function __construct(
        public GetReportingPeriodAction $getReportingPeriodAction,
    ) {}

    /**
     * Get time series data for any model
     *
     * @param string|Model $model Model class name or instance
     * @param array $aggregations Array of aggregations - can be simple or complex
     * @param array $filters Optional where clauses
     * @param string $timestampColumn Name of the timestamp column (default: 'timestamp')
     * @return Collection
     */
    public function getTimeSeries(
        string|Model $model,
        array $aggregations = [],
        array $filters = [],
        string $timestampColumn = 'timestamp'
    ): Collection
    {
        [$startDate, $endDate] = $this->getReportingPeriodAction->handle();
        $diffInHours = $startDate->diffInHours($endDate);

        $interval = $this->determineInterval($diffInHours);

        $data = $this->fetchGroupedData(
            $model,
            $startDate,
            $endDate,
            $interval,
            $aggregations,
            $filters,
            $timestampColumn
        );

        return $this->fillMissingIntervals($data, $startDate, $endDate, $interval, $aggregations);
    }

    /**
     * Determine the appropriate time interval based on the date range
     *
     * @param float $diffInHours
     * @return array
     */
    public function determineInterval(float $diffInHours): array
    {
        if ($diffInHours <= 2) {
            return ['interval' => 'minute', 'minutes' => 1];
        } elseif ($diffInHours <= 48) {
            return ['interval' => 'hour', 'minutes' => 60];
        } elseif ($diffInHours <= 168) { // 7 days
            return ['interval' => '4hours', 'minutes' => 240];
        } else {
            return ['interval' => '6hours', 'minutes' => 360];
        }
    }

    /**
     * Fetch grouped data from the database
     *
     * @param string|Model $model
     * @param Carbon $startDate
     * @param Carbon $endDate
     * @param array $interval
     * @param array $aggregations
     * @param array $filters
     * @param string $timestampColumn
     * @return Collection
     */
    private function fetchGroupedData(
        string|Model $model,
        Carbon $startDate,
        Carbon $endDate,
        array $interval,
        array $aggregations,
        array $filters,
        string $timestampColumn
    ): Collection {
        $query = is_string($model) ? $model::query() : $model->newQuery();
        $query->whereBetween($timestampColumn, [
            $startDate->timestamp,
            $endDate->timestamp
        ]);

        $this->applyFilters($query, $filters);

        $groupByExpression = $this->buildGroupByExpression($interval, $timestampColumn);
        $selectStatements = [
            DB::raw($groupByExpression . ' as time_bucket'),
            DB::raw('COUNT(*) as count')
        ];

        foreach ($aggregations as $key => $config) {
            if (is_string($config)) {
                $selectStatements[] = DB::raw($config);
            } elseif (is_array($config)) {
                if (isset($config['raw'])) {
                    $selectStatements[] = DB::raw($config['raw']);
                } elseif (isset($config['column']) && isset($config['functions'])) {
                    foreach ($config['functions'] as $function) {
                        $alias = strtolower($function) . '_' . $config['column'];
                        $selectStatements[] = DB::raw("$function({$config['column']}) as $alias");
                    }
                } elseif (isset($config['case'])) {
                    $caseStatement = $this->buildCaseStatement($config['case']);
                    $selectStatements[] = DB::raw($caseStatement);
                } else {
                    $column = $key;
                    foreach ($config as $function) {
                        $alias = strtolower($function) . '_' . $column;
                        $selectStatements[] = DB::raw("$function($column) as $alias");
                    }
                }
            }
        }

        return $query
            ->select($selectStatements)
            ->groupBy('time_bucket')
            ->orderBy('time_bucket')
            ->get();
    }

    /**
     * Apply filters to the query
     *
     * @param Builder $query
     * @param array $filters
     */
    private function applyFilters(Builder $query, array $filters): void
    {
        foreach ($filters as $key => $value) {
            if (is_array($value)) {
                if (isset($value['operator'])) {
                    $query->where($key, $value['operator'], $value['value']);
                } elseif (isset($value['in'])) {
                    $query->whereIn($key, $value['in']);
                } elseif (isset($value['between'])) {
                    $query->whereBetween($key, $value['between']);
                } else {
                    $query->where($key, $value);
                }
            } elseif (!is_null($value)) {
                $query->where($key, $value);
            }
        }
    }

    /**
     * Build a CASE statement from configuration
     *
     * @param array $config
     * @return string
     */
    private function buildCaseStatement(array $config): string
    {
        $type = $config['type'] ?? 'SUM';
        $conditions = $config['conditions'];
        $alias = $config['alias'];
        $else = $config['else'] ?? 'NULL';

        $caseSQL = "CASE";
        foreach ($conditions as $condition) {
            $when = $condition['when'];
            $then = $condition['then'] ?? 1;
            $caseSQL .= " WHEN $when THEN $then";
        }
        $caseSQL .= " ELSE $else END";

        return "$type($caseSQL) as $alias";
    }

    /**
     * Build the GROUP BY expression based on the interval
     *
     * @param array $interval
     * @param string $timestampColumn
     * @return string
     */
    private function buildGroupByExpression(array $interval, string $timestampColumn): string
    {
        $minutes = $interval['minutes'];

        return match (DB::getDriverName()) {
            'pgsql' => "FLOOR(EXTRACT(EPOCH FROM $timestampColumn) / ($minutes * 60)) * ($minutes * 60)",
            'sqlite' => "CAST(($timestampColumn / ($minutes * 60)) AS INTEGER) * ($minutes * 60)",
            default => "FLOOR($timestampColumn / ($minutes * 60)) * ($minutes * 60)",
        };
    }

    /**
     * Fill in missing intervals with zero/null values
     *
     * @param Collection $data
     * @param Carbon $startDate
     * @param Carbon $endDate
     * @param array $interval
     * @param array $aggregations
     * @return Collection
     */
    private function fillMissingIntervals(
        Collection $data,
        Carbon $startDate,
        Carbon $endDate,
        array $interval,
        array $aggregations
    ): Collection {
        $result = collect();
        $dataByBucket = $data->keyBy('time_bucket');

        $current = $startDate->copy();
        $minutes = $interval['minutes'];

        $defaultValues = [
            'count' => 0,
        ];

        foreach ($aggregations as $key => $config) {
            if (is_string($config)) {
                continue;
            } elseif (is_array($config)) {
                if (isset($config['raw']) && preg_match('/as\s+(\w+)$/i', $config['raw'], $matches)) {
                    $defaultValues[$matches[1]] = null;
                } elseif (isset($config['column']) && isset($config['functions'])) {
                    foreach ($config['functions'] as $function) {
                        $alias = strtolower($function) . '_' . $config['column'];
                        $defaultValues[$alias] = null;
                    }
                } elseif (isset($config['case'])) {
                    $defaultValues[$config['case']['alias']] = 0;
                } else {
                    $column = $key;
                    foreach ($config as $function) {
                        $alias = strtolower($function) . '_' . $column;
                        $defaultValues[$alias] = null;
                    }
                }
            }
        }

        while ($current <= $endDate) {
            $bucket = floor($current->timestamp / ($minutes * 60)) * ($minutes * 60);

            if ($dataByBucket->has($bucket)) {
                $item = $dataByBucket->get($bucket)->toArray();
                $item['timestamp'] = $bucket;
                $item['datetime'] = Carbon::createFromTimestamp($bucket)->toIso8601String();
                $result->push($item);
            } else {
                $result->push(array_merge([
                    'timestamp' => $bucket,
                    'datetime' => Carbon::createFromTimestamp($bucket)->toIso8601String(),
                ], $defaultValues));
            }

            $current->addMinutes($minutes);
        }

        return $result;
    }

    /**
     * Get summary statistics for a date range
     *
     * @param string|Model $model
     * @param Carbon $startDate
     * @param Carbon $endDate
     * @param array $aggregations
     * @param array $filters
     * @param string $timestampColumn
     * @return array
     */
    public function getSummaryStats(
        string|Model $model,
        array $aggregations = [],
        array $filters = [],
        string $timestampColumn = 'timestamp'
    ): array {
        $query = is_string($model) ? $model::query() : $model->newQuery();

        [$startDate, $endDate] = $this->getReportingPeriodAction->handle();
        $query->whereBetween($timestampColumn, [
            $startDate->timestamp,
            $endDate->timestamp
        ]);

        $this->applyFilters($query, $filters);

        $selectStatements = ['COUNT(*) as total_count'];

        foreach ($aggregations as $key => $config) {
            if (is_string($config)) {
                $selectStatements[] = $config;
            } elseif (is_array($config)) {
                if (isset($config['raw'])) {
                    $selectStatements[] = $config['raw'];
                } elseif (isset($config['column']) && isset($config['functions'])) {
                    foreach ($config['functions'] as $function) {
                        $alias = strtolower($function) . '_' . $config['column'];
                        $selectStatements[] = "$function({$config['column']}) as $alias";
                    }
                    // Add standard deviation if we have AVG
                    if (in_array('AVG', $config['functions'])) {
                        $selectStatements[] = "STDDEV({$config['column']}) as stddev_{$config['column']}";
                    }
                } elseif (isset($config['case'])) {
                    $selectStatements[] = $this->buildCaseStatement($config['case']);
                } else {
                    // Legacy format
                    $column = $key;
                    foreach ($config as $function) {
                        $alias = strtolower($function) . '_' . $column;
                        $selectStatements[] = "$function($column) as $alias";
                    }
                    if (in_array('AVG', $config)) {
                        $selectStatements[] = "STDDEV($column) as stddev_$column";
                    }
                }
            }
        }

        return $query
            ->selectRaw(implode(', ', $selectStatements))
            ->first()
            ->toArray();
    }
}
