<?php

namespace App\Actions\Analytics\Generic;

use DB;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

class GetAverageAction
{
    public function handle(string $model, string $column, string $identifier = null): ?int
    {
        $this->ensureValidModel($model);
        /** @var Builder $query */
        $query = $model::query();

        if ($identifier) {
            $query = $query->where($query->qualifyColumn('identifier'), $identifier);
        }

        $result = $query
            ->betweenAnalyticsDates()
            ->whereCurrentEnvironment()
            ->groupBy("environment_id")
            ->select([
                DB::raw("CEIL(AVG(" . $query->qualifyColumn($column) . ")) AS average"),
                DB::raw("COUNT(*) AS total_count"),
            ])
            ->first();

        \Log::info("Data", $result->toArray());

        return $result->average ?? null;
    }

    private function ensureValidModel($model): void {
        if (!class_exists($model) || !is_subclass_of($model, Model::class)) {
            throw new InvalidArgumentException("Invalid model class: {$model}");
        }

        if (!method_exists($model, 'whereCurrentEnvironment')) {
            throw new InvalidArgumentException("Model {$model} needs EventQueryScopes trait");
        }
    }
}
