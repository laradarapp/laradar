<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * What an alert can be about. All of them are on until somebody switches them off, and tell nobody who has not asked.
 */
enum AlertTrigger: string
{
    case NewException = 'new_exception';
    case FailedJobs = 'failed_jobs';
    case FailedTask = 'failed_task';
    case ServerErrors = 'server_errors';
    case NoEvents = 'no_events';
    // About the install itself and no environment, so it has no rule.
    case Install = 'install';

    /**
     * @return list<self> those that each environment has a rule for
     */
    public static function ofEnvironments(): array
    {
        return [self::NewException, self::FailedJobs, self::FailedTask, self::ServerErrors, self::NoEvents];
    }

    /**
     * @return int how often, what share in percent, or for how many hours
     */
    public function defaultThreshold(): int
    {
        return match ($this) {
            self::NewException, self::FailedTask => 1,
            self::FailedJobs => 10,
            self::ServerErrors => 5,
            self::NoEvents => 24,
            self::Install => 0,
        };
    }

    /**
     * @return int the least is always 1
     */
    public function highestThreshold(): int
    {
        return match ($this) {
            self::NewException => 10_000,
            self::FailedJobs => 1_000_000,
            self::FailedTask => 1_000,
            self::ServerErrors => 100,
            self::NoEvents => 168,
            self::Install => 0,
        };
    }

    /**
     * For how many hours the same subject is not found again: after the hours that a finding covers, or for a state after
     * it ended. A new exception is found once, and every silence is a new one.
     */
    public function coolDownHours(): int
    {
        return match ($this) {
            self::FailedJobs, self::FailedTask => 6,
            self::ServerErrors, self::Install => 1,
            self::NewException, self::NoEvents => 0,
        };
    }

    /**
     * Whether it lasts until it ends. Anything else has happened, and that is all.
     */
    public function isState(): bool
    {
        return in_array($this, [self::ServerErrors, self::NoEvents, self::Install], true);
    }
}
