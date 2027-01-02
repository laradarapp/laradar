<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\AlertMessageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * What is told at one time about one environment, or about the install.
 *
 * @property int $id
 * @property int|null $environment_id
 * @property CarbonImmutable $created_at
 * @property-read Environment|null $environment
 */
#[Fillable(['environment_id', 'created_at'])]
#[UseFactory(AlertMessageFactory::class)]
final class AlertMessage extends Model
{
    /** @use HasFactory<AlertMessageFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    /**
     * @return BelongsTo<Environment, $this>
     */
    public function environment(): BelongsTo
    {
        return $this->belongsTo(Environment::class);
    }

    /**
     * @return HasMany<AlertFinding, $this>
     */
    public function findings(): HasMany
    {
        return $this->hasMany(AlertFinding::class, 'message_id');
    }

    /**
     * @return HasMany<AlertDelivery, $this>
     */
    public function deliveries(): HasMany
    {
        return $this->hasMany(AlertDelivery::class, 'message_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime'];
    }
}
