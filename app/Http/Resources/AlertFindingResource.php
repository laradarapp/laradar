<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\AlertDelivery;
use App\Models\AlertFinding;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

/**
 * @mixin AlertFinding
 */
final class AlertFindingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'trigger' => $this->trigger->value,
            'hour' => $this->hour->toJSON(),
            // The message of an exception is for the mail. On the page one click leads to it.
            'data' => Arr::except($this->data, 'message'),
            'told' => $this->told(),
        ];
    }

    /**
     * @return 'sent'|'waiting'|'failed'|null null when there was nobody to tell. Of several people it is enough that one was reached
     */
    private function told(): ?string
    {
        // Soon, or once fewer messages were sent within an hour.
        if ($this->settled_at === null) {
            return 'waiting';
        }

        $deliveries = $this->message->deliveries ?? collect();

        return match (true) {
            $deliveries->isEmpty() => null,
            $deliveries->contains(fn (AlertDelivery $delivery): bool => $delivery->sent_at !== null) => 'sent',
            $deliveries->every(fn (AlertDelivery $delivery): bool => $delivery->failed_at !== null) => 'failed',
            default => 'waiting',
        };
    }
}
