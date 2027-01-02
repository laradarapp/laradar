<?php

declare(strict_types=1);

namespace App\Actions\Alerts;

use App\Enums\DeliveryOutcome;
use App\Models\AlertDelivery;
use App\Models\AlertMessage;
use App\Services\Mail\MailService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sends what is due. Each delivery is claimed before it is sent and marked after, and nothing is sent within a transaction:
 * a process that dies in between sends one copy, and never none.
 */
final readonly class DeliverMessagesAction
{
    /** After this nothing more is begun. The rest is due in the next round. */
    private const int SENDING_SECONDS = 40;

    /** More than can be sent in that time. */
    private const int MOST_DUE = 1_000;

    /** In minutes. Longer than one mail can take, or another notifier would send it meanwhile. */
    private const int CLAIM = 5;

    /** In minutes, after each attempt that delivered nothing. The last one repeats. */
    private const array PAUSES = [1, 2, 4, 8, 16, 32, 60];

    /** In minutes, after each attempt that may have delivered. Long, so that a server that hangs for a while is outlasted. */
    private const array PAUSES_WHEN_UNCERTAIN = [10, 120];

    /** A server that takes every mail and never confirms one in time makes this many copies. */
    private const int MOST_UNCERTAIN = 3;

    private const int GIVEN_UP_AFTER_HOURS = 6;

    public function __construct(
        private DescribeMessageAction $describe,
        private FindOperatorAction $findOperator,
        private MailService $mail,
    ) {}

    /**
     * @param  callable(): bool  $isStopped  asked before each delivery
     */
    public function __invoke(callable $isStopped): void
    {
        $until = now()->addSeconds(self::SENDING_SECONDS);

        try {
            foreach ($this->due() as $delivery) {
                if ($isStopped() || now()->greaterThanOrEqualTo($until)) {
                    return;
                }

                if ($this->claim($delivery)) {
                    $this->deliver($delivery);
                }
            }
        } finally {
            $this->mail->disconnect();
        }
    }

    /**
     * The first of every environment before the second of any, so that one with many does not hold up the others.
     *
     * @return iterable<int, AlertDelivery>
     */
    private function due(): iterable
    {
        return AlertDelivery::query()
            ->select('alert_deliveries.*')
            ->join('alert_messages', 'alert_messages.id', '=', 'alert_deliveries.message_id')
            ->whereNull('sent_at')->whereNull('failed_at')->where('next_attempt_at', '<=', now())
            ->orderByRaw('row_number() OVER (PARTITION BY alert_messages.environment_id ORDER BY next_attempt_at, alert_deliveries.id)')
            ->orderBy('next_attempt_at')->orderBy('alert_deliveries.id')
            ->limit(self::MOST_DUE)
            ->get();
    }

    /**
     * Puts the next attempt off before this one begins. If this process dies, that is when it is tried again.
     *
     * @return bool false when another notifier has it
     */
    private function claim(AlertDelivery $delivery): bool
    {
        return AlertDelivery::query()->whereKey($delivery->id)
            ->whereNull('sent_at')->whereNull('failed_at')->where('next_attempt_at', '<=', now())
            ->update(['attempts' => DB::raw('attempts + 1'), 'next_attempt_at' => now()->addMinutes(self::CLAIM)]) === 1;
    }

    private function deliver(AlertDelivery $delivery): void
    {
        // It may have been deleted with its environment.
        $message = $delivery->message()->with('environment')->first();
        $address = $message === null ? null : $this->address($delivery, $message->environment?->id);

        if ($address === null) {
            $delivery->delete();

            return;
        }

        $outcome = $this->send($address, $message);
        $stored = AlertDelivery::query()->whereKey($delivery->id);

        if ($outcome === DeliveryOutcome::Sent) {
            $stored->update(['sent_at' => now()]);

            return;
        }

        $uncertain = $delivery->uncertain + ($outcome === DeliveryOutcome::Uncertain ? 1 : 0);

        // Decided only here, so one that became old while the notifier was away is tried once more.
        if ($uncertain >= self::MOST_UNCERTAIN || $message->created_at->addHours(self::GIVEN_UP_AFTER_HOURS)->isPast()) {
            $stored->update(['uncertain' => $uncertain, 'failed_at' => now()]);
            Log::error('An alert was not delivered, and is not tried again.', ['message' => $message->id]);

            return;
        }

        $pause = $outcome === DeliveryOutcome::Uncertain
            ? self::PAUSES_WHEN_UNCERTAIN[$uncertain - 1]
            : self::PAUSES[$delivery->attempts] ?? self::PAUSES[array_key_last(self::PAUSES)];
        $stored->update(['uncertain' => $uncertain, 'next_attempt_at' => now()->addMinutes($pause)]);
    }

    private function send(string $address, AlertMessage $message): DeliveryOutcome
    {
        try {
            $words = ($this->describe)($message);
        } catch (Throwable $exception) {
            // Our own fault, and no reason to hold up what is due behind it.
            Log::error('An alert could not be put into words.', ['message' => $message->id, 'error' => $exception::class]);

            return DeliveryOutcome::Refused;
        }

        return $this->mail->sendAlert($address, $words);
    }

    /**
     * Who may have it is decided at the moment of sending.
     */
    private function address(AlertDelivery $delivery, ?int $environmentId): ?string
    {
        if ($delivery->user_id === null) {
            return ($this->findOperator)();
        }

        return DB::table('users')
            ->join('alert_subscriptions', 'alert_subscriptions.user_id', '=', 'users.id')
            ->join('environments', 'environments.id', '=', 'alert_subscriptions.environment_id')
            ->join('team_user', fn ($join) => $join
                ->on('team_user.team_id', '=', 'environments.team_id')
                ->on('team_user.user_id', '=', 'users.id'))
            ->where('users.id', $delivery->user_id)
            ->where('environments.id', $environmentId)
            ->value('users.email');
    }
}
