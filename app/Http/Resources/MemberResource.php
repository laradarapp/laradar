<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A user as a member of the team they were read through.
 *
 * @mixin User
 */
final class MemberResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $joinedAt = $this->resource->getRelationValue('pivot')->joined_at;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->resource->getRelationValue('pivot')->role,
            'has_two_factor' => $this->two_factor_confirmed_at !== null,
            'joined_at' => $joinedAt === null ? null : CarbonImmutable::parse($joinedAt)->toJSON(),
            'is_you' => $this->resource->is($request->user()),
        ];
    }
}
