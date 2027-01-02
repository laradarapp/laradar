<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AlertTrigger;
use Carbon\CarbonImmutable;
use Database\Factories\AlertRuleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One trigger of one environment that somebody has changed. Its key is both together, which Eloquent cannot update by, so
 * change a row through a query that names both.
 *
 * @property int $environment_id
 * @property AlertTrigger $trigger
 * @property bool $is_on
 * @property int $threshold
 * @property CarbonImmutable $watched_since when it was switched on
 * @property CarbonImmutable|null $changed_at when only its threshold was changed since
 */
#[Fillable(['environment_id', 'trigger', 'is_on', 'threshold', 'watched_since', 'changed_at'])]
#[UseFactory(AlertRuleFactory::class)]
final class AlertRule extends Model
{
    /** @use HasFactory<AlertRuleFactory> */
    use HasFactory;

    public $timestamps = false;

    public $incrementing = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'trigger' => AlertTrigger::class,
            'is_on' => 'boolean',
            'watched_since' => 'immutable_datetime',
            'changed_at' => 'immutable_datetime',
        ];
    }
}
