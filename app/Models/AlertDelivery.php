<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\AlertDeliveryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One message to one person. It waits until it is sent or given up, and is gone if the person may not have it any more.
 *
 * @property int $id
 * @property int $message_id
 * @property string $channel
 * @property int|null $user_id null for the operator of the install
 * @property int $attempts
 * @property int $uncertain the attempts after which it may have arrived all the same
 * @property CarbonImmutable $next_attempt_at
 * @property CarbonImmutable|null $sent_at
 * @property CarbonImmutable|null $failed_at
 * @property-read AlertMessage $message
 * @property-read User|null $user
 */
#[Fillable(['message_id', 'channel', 'user_id', 'attempts', 'uncertain', 'next_attempt_at', 'sent_at', 'failed_at'])]
#[UseFactory(AlertDeliveryFactory::class)]
final class AlertDelivery extends Model
{
    /** @use HasFactory<AlertDeliveryFactory> */
    use HasFactory;

    public const string MAIL = 'mail';

    public $timestamps = false;

    /**
     * @return BelongsTo<AlertMessage, $this>
     */
    public function message(): BelongsTo
    {
        return $this->belongsTo(AlertMessage::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'next_attempt_at' => 'immutable_datetime',
            'sent_at' => 'immutable_datetime',
            'failed_at' => 'immutable_datetime',
        ];
    }
}
