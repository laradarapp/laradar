<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AlertTrigger;
use Carbon\CarbonImmutable;
use Database\Factories\AlertFindingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Something that a trigger found: suspected until a later round finds it again.
 *
 * @property int $id
 * @property int|null $environment_id null for what is about the install itself
 * @property AlertTrigger $trigger
 * @property string $subject what it is about: a hash, a word, empty for the whole environment, or self::TOO_MANY
 * @property CarbonImmutable $hour
 * @property CarbonImmutable $covers_until the start of the last hour that it speaks for
 * @property array<string, mixed> $data what a message and the page show
 * @property CarbonImmutable $suspected_at
 * @property CarbonImmutable|null $confirmed_at
 * @property CarbonImmutable|null $ended_at of a state only
 * @property CarbonImmutable|null $settled_at when it was put into a message, or there was nobody to tell
 * @property int|null $message_id
 * @property-read AlertMessage|null $message
 */
#[Fillable([
    'environment_id', 'trigger', 'subject', 'hour', 'covers_until', 'data', 'suspected_at', 'confirmed_at', 'ended_at', 'settled_at',
    'message_id',
])]
#[UseFactory(AlertFindingFactory::class)]
final class AlertFinding extends Model
{
    /** @use HasFactory<AlertFindingFactory> */
    use HasFactory;

    /** The subject of one finding that stands for more than can be listed. */
    public const string TOO_MANY = '*';

    public $timestamps = false;

    /**
     * @return BelongsTo<AlertMessage, $this>
     */
    public function message(): BelongsTo
    {
        return $this->belongsTo(AlertMessage::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'trigger' => AlertTrigger::class,
            'hour' => 'immutable_datetime',
            'covers_until' => 'immutable_datetime',
            'data' => 'array',
            'suspected_at' => 'immutable_datetime',
            'confirmed_at' => 'immutable_datetime',
            'ended_at' => 'immutable_datetime',
            'settled_at' => 'immutable_datetime',
        ];
    }
}
