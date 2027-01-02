<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\AlertSettingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One for each environment, made when it is first judged or its alerts are first changed. Its row is the lock of all that
 * is stored about the alerts of the environment: see LockAlertsAction.
 *
 * @property int $environment_id
 * @property CarbonImmutable|null $evaluated_at
 * @property CarbonImmutable|null $new_since
 * @property bool $includes_messages
 * @property CarbonImmutable $created_at
 */
#[Fillable(['environment_id', 'evaluated_at', 'new_since', 'includes_messages', 'created_at'])]
#[UseFactory(AlertSettingFactory::class)]
final class AlertSetting extends Model
{
    /** @use HasFactory<AlertSettingFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    public $incrementing = false;

    protected $primaryKey = 'environment_id';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'evaluated_at' => 'immutable_datetime',
            'new_since' => 'immutable_datetime',
            'includes_messages' => 'boolean',
            'created_at' => 'immutable_datetime',
        ];
    }
}
