<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\ReadsToken;
use App\Policies\EnvironmentPolicy;
use Carbon\CarbonImmutable;
use Database\Factories\EnvironmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\RouteKey;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $uuid
 * @property int $team_id
 * @property string $name
 * @property string $classification
 * @property string $token_hash
 * @property string $token
 * @property CarbonImmutable|null $token_rotated_at
 * @property int|null $token_rotated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Team $team
 * @property-read User|null $tokenRotator
 */
#[Fillable(['uuid', 'name', 'classification', 'token_hash', 'token'])]
#[Hidden(['token_hash', 'token'])]
#[RouteKey('uuid')]
#[UseFactory(EnvironmentFactory::class)]
#[UsePolicy(EnvironmentPolicy::class)]
final class Environment extends Model
{
    /** @use HasFactory<EnvironmentFactory> */
    use HasFactory;

    use ReadsToken;

    /**
     * @return BelongsTo<Team, $this>
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function tokenRotator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'token_rotated_by');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'token' => 'encrypted',
            'token_rotated_at' => 'immutable_datetime',
        ];
    }
}
