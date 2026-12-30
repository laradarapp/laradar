<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Environment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Never contains the ingest token. Only the settings page receives that.
 *
 * @mixin Environment
 */
final class EnvironmentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'name' => $this->name,
            'classification' => $this->classification,
            // Only where a list spans several teams.
            'team' => $this->whenHas('team_name'),
        ];
    }
}
