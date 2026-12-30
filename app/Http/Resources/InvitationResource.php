<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\TeamInvitation;
use App\Services\Mail\MailService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * For owners only: whoever has the link can join.
 *
 * @mixin TeamInvitation
 */
final class InvitationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $token = $this->resource->readableToken();

        return [
            'id' => $this->id,
            'email' => $this->email,
            'role' => $this->role->value,
            // Null when their account is gone.
            'invited_by' => $this->inviter?->name,
            'expires_at' => $this->expires_at->toJSON(),
            'link' => $token === null ? null : app(MailService::class)->link('invitations.show', ['token' => $token]),
        ];
    }
}
