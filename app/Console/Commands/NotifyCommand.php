<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Alerts\ComposeMessageAction;
use App\Actions\Alerts\DeliverMessagesAction;
use App\Actions\Alerts\EvaluateEnvironmentAction;
use App\Actions\Alerts\EvaluateInstallAction;
use App\Actions\Alerts\FindOperatorAction;
use App\Actions\Alerts\PruneAlertsAction;
use App\Models\AlertFinding;
use App\Models\AlertSetting;
use App\Models\Environment;
use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\ClickHouseException;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Throwable;

/**
 * Nothing depends on this process. Ingest and the drainer neither wait for it nor read its tables, and it writes neither to
 * ClickHouse nor to the spool.
 */
#[Signature('laradar:notify {--once : Look once, send what is due, and stop}')]
#[Description('Look for problems every minute and send alerts. Exits every hour, so run it under a supervisor')]
final class NotifyCommand extends Command
{
    /** From the start of one round to that of the next. */
    private const int ROUND_SECONDS = 60;

    /** Any number that nothing else on this database takes a lock on. */
    private const int LOCK = 5_271_009;

    private bool $isStopping = false;

    public function handle(
        EvaluateInstallAction $evaluateInstall,
        EvaluateEnvironmentAction $evaluateEnvironment,
        ComposeMessageAction $compose,
        DeliverMessagesAction $deliver,
        PruneAlertsAction $prune,
        FindOperatorAction $findOperator,
        ClickHouse $clickHouse,
    ): int {
        $this->isStopping = false;
        // As the first process of a container it would otherwise ignore both, and be killed after the grace period.
        $this->trap([SIGTERM, SIGINT], function (): void {
            $this->isStopping = true;
        });

        if ($findOperator->isMistyped()) {
            Log::error('LARADAR_OPERATOR_EMAIL is not an email address, so nobody is told about the health of this install.');
        }

        $stopAt = now()->addHour();
        $isPruned = false;
        $hasWaited = false;

        while (! $this->isStopping && now()->lessThan($stopAt)) {
            $nextAt = now()->addSeconds(self::ROUND_SECONDS);
            $isComplete = false;

            try {
                // It only saves work. If it goes with a lost connection, the claim of each delivery keeps two from sending the same.
                if (! DB::scalar('SELECT pg_try_advisory_lock(?)', [self::LOCK])) {
                    if ($this->option('once')) {
                        $this->error('Another laradar:notify is at work on this database.');

                        return self::FAILURE;
                    }

                    $hasWaited || Log::warning('Another laradar:notify is at work on this database, so this one waits.');
                    $hasWaited = true;
                } else {
                    try {
                        if (! $isPruned) {
                            $prune();
                            $isPruned = true;
                        }

                        $isComplete = $this->look($evaluateInstall, $evaluateEnvironment, $compose, $clickHouse);
                        $deliver(fn (): bool => $this->isStopping);

                        DB::table('alert_notifier')->update(['ran_at' => now(), ...($isComplete ? ['completed_at' => now()] : [])]);
                    } finally {
                        $this->unlock();
                    }
                }
            } catch (Throwable $exception) {
                // PostgreSQL may be away, or its tables not there yet after an upgrade.
                $this->logFailure('Alerts could not be checked. It is tried again in a minute.', $exception);
                $isComplete = false;
            }

            if ($this->option('once')) {
                return $isComplete ? self::SUCCESS : self::FAILURE;
            }

            while (! $this->isStopping && now()->lessThan($nextAt)) {
                Sleep::for(1)->second();
            }
        }

        return self::SUCCESS;
    }

    /**
     * Judges the install and every environment, and stores what there is to tell.
     *
     * @return bool whether all of them were answered, and everything that was found can be told
     */
    private function look(
        EvaluateInstallAction $evaluateInstall,
        EvaluateEnvironmentAction $evaluateEnvironment,
        ComposeMessageAction $compose,
        ClickHouse $clickHouse,
    ): bool {
        // Without an answer of ClickHouse nobody knows anything, which is not the same as nothing.
        $isComplete = $evaluateInstall()->canBeRead() && $this->judge($evaluateEnvironment, $clickHouse);

        // Also of an earlier round, which died or had sent its most.
        $toTell = AlertFinding::query()->whereNotNull('confirmed_at')->whereNull('settled_at')->distinct()->pluck('environment_id');

        foreach ($toTell as $environmentId) {
            try {
                $compose($environmentId);
            } catch (Throwable $exception) {
                $this->logFailure('What was found could not be put into a message. It is tried again in the next round.', $exception);
                $isComplete = false;
                // One that fails must not keep the others from being told. But if PostgreSQL is away, this ends the round.
                DB::select('SELECT 1');
            }
        }

        return $isComplete;
    }

    private function judge(EvaluateEnvironmentAction $evaluate, ClickHouse $clickHouse): bool
    {
        $isComplete = true;
        // The one that has waited longest first.
        $environments = Environment::query()
            ->select('environments.id', 'environments.uuid')
            ->leftJoin('alert_settings', 'alert_settings.environment_id', '=', 'environments.id')
            ->orderByRaw('alert_settings.evaluated_at NULLS FIRST')->orderBy('environments.id')
            ->get();

        foreach ($environments as $environment) {
            if ($this->isStopping) {
                return false;
            }

            try {
                $isAnswered = $evaluate($environment);
            } catch (Throwable $exception) {
                // One that fails every time must not keep the others from their turn. If PostgreSQL is away, this fails too.
                AlertSetting::query()->whereKey($environment->id)->update(['evaluated_at' => now()]);
                $this->logFailure('An environment could not be judged. It is tried again in the next round.', $exception);
                $isComplete = false;

                continue;
            }

            if (! $isAnswered) {
                $isComplete = false;

                try {
                    $clickHouse->ping();
                } catch (ClickHouseException) {
                    return false;
                }
            }
        }

        return $isComplete;
    }

    private function unlock(): void
    {
        try {
            DB::select('SELECT pg_advisory_unlock(?)', [self::LOCK]);
        } catch (QueryException) {
            // The connection is gone, and the lock with it.
        }
    }

    /**
     * Never the exception itself: its message could hold what was found, or an address.
     */
    private function logFailure(string $message, Throwable $exception): void
    {
        Log::error($message, [
            'exception' => $exception::class,
            ...($exception instanceof QueryException ? ['sqlstate' => $exception->errorInfo[0] ?? $exception->getCode()] : []),
            ...($exception instanceof ClickHouseException ? ['code' => $exception->getCode(), 'error' => $exception->errorName] : []),
        ]);
    }
}
