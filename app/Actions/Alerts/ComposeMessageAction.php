<?php

declare(strict_types=1);

namespace App\Actions\Alerts;

use App\Models\AlertDelivery;
use App\Models\AlertFinding;
use App\Models\AlertMessage;
use App\Services\Mail\MailService;
use Illuminate\Support\Facades\DB;

/**
 * Puts all that was found in an environment, or about the install, into one message, with a delivery for each person who is
 * to get it. All of it is stored before anything is sent, so a notifier that dies loses nothing.
 */
final readonly class ComposeMessageAction
{
    /** In an hour, for each environment and for the install. What is found beyond that waits for the next message. */
    private const int MOST_MESSAGES = 6;

    public function __construct(
        private LockAlertsAction $lock,
        private FindOperatorAction $findOperator,
        private MailService $mail,
    ) {}

    /**
     * @param  int|null  $environmentId  null for the install
     */
    public function __invoke(?int $environmentId): void
    {
        DB::transaction(function () use ($environmentId): void {
            if (! $this->isLocked($environmentId)) {
                return;
            }

            $findings = AlertFinding::query()->where('environment_id', $environmentId)->whereNotNull('confirmed_at')->whereNull('settled_at');

            if (! (clone $findings)->exists()) {
                return;
            }

            $recipients = $this->mail->isOn() ? $this->recipients($environmentId) : [];

            // Whoever switches alerts on later does not get old ones.
            if ($recipients === []) {
                $findings->update(['settled_at' => now()]);

                return;
            }

            $recent = AlertMessage::query()->where('environment_id', $environmentId)->where('created_at', '>', now()->subHour())->count();

            if ($recent >= self::MOST_MESSAGES) {
                return;
            }

            $message = AlertMessage::query()->create(['environment_id' => $environmentId]);
            $message->deliveries()->insert(array_map(fn (?int $userId): array => [
                'message_id' => $message->id,
                'channel' => AlertDelivery::MAIL,
                'user_id' => $userId,
                'next_attempt_at' => now(),
            ], $recipients));
            $findings->update(['settled_at' => now(), 'message_id' => $message->id]);
        });
    }

    private function isLocked(?int $environmentId): bool
    {
        return $environmentId === null
            ? DB::table('alert_notifier')->lockForUpdate()->exists()
            : ($this->lock)($environmentId) !== null;
    }

    /**
     * @return list<int|null> null is the operator of the install
     */
    private function recipients(?int $environmentId): array
    {
        if ($environmentId === null) {
            return ($this->findOperator)() === null ? [] : [null];
        }

        return DB::table('alert_subscriptions')
            ->join('environments', 'environments.id', '=', 'alert_subscriptions.environment_id')
            ->join('team_user', fn ($join) => $join
                ->on('team_user.team_id', '=', 'environments.team_id')
                ->on('team_user.user_id', '=', 'alert_subscriptions.user_id'))
            ->where('alert_subscriptions.environment_id', $environmentId)
            ->orderBy('alert_subscriptions.user_id')
            ->pluck('alert_subscriptions.user_id')
            ->all();
    }
}
