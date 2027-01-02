<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Alerts\FindLastCheckAction;
use App\Actions\Alerts\FindOperatorAction;
use App\Actions\Ingest\FindMissingTablesAction;
use App\Models\AlertDelivery;
use App\Services\ClickHouse\ClickHouse;
use App\Services\Mail\MailService;
use App\Services\Spool\Spool;
use App\Services\Spool\SpoolStatus;
use Closure;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Number;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Throwable;

#[Signature('laradar:status')]
#[Description('Show what waits in the spool, what is in quarantine, whether both databases answer, whether ClickHouse has its tables, and when alerts were last checked')]
final class StatusCommand extends Command
{
    /**
     * A backlog or a quarantine is reported but is not a failure of this command. A missing table or a full disk is one:
     * nothing is stored until that is repaired. Alerts never are one, because no event depends on them.
     */
    public function handle(
        SpoolStatus $spool,
        ClickHouse $clickHouse,
        FindMissingTablesAction $findMissingTables,
        FindLastCheckAction $findLastCheck,
        FindOperatorAction $findOperator,
        MailService $mail,
    ): int {
        // Each check runs whatever the others find.
        $results = [
            $this->reportSpool($spool),
            $this->reportClickHouse($clickHouse, $findMissingTables),
            $this->reportConnection('PostgreSQL', fn () => DB::select('select 1')),
        ];
        $this->reportAlerts($findLastCheck, $findOperator, $mail);

        return in_array(false, $results, true) ? self::FAILURE : self::SUCCESS;
    }

    private function reportSpool(SpoolStatus $spool): bool
    {
        try {
            $status = $spool->read();
        } catch (Throwable $exception) {
            $this->components->error("The spool could not be read. {$exception->getMessage()}");

            return false;
        }

        $this->components->twoColumnDetail('Waiting batches', (string) $status->waiting);
        $this->components->twoColumnDetail('Size', Number::fileSize($status->waitingBytes, maxPrecision: 1));
        $this->components->twoColumnDetail('Oldest', $status->oldestAge ?? 'none');
        $this->components->twoColumnDetail('In quarantine', (string) $status->quarantined);

        if ($status->quarantined > 0) {
            $this->components->info('To store what is in quarantine again: php artisan laradar:drain --retry-quarantined');
        }

        if ($status->isFull) {
            $this->components->twoColumnDetail('Disk of the spool', '<fg=red>almost full</>');
            $this->line('  The drainer waits until '.Number::fileSize(Spool::RESERVE_BYTES).' are free. Nothing is lost: accepted events wait '
                .'in the spool. What is in quarantine may take the space: see "Purging quarantine" in the guide.');
        }

        if ($status->isFull === null) {
            $this->components->twoColumnDetail('Disk of the spool', '<fg=red>its free space could not be read</>');
        }

        return $status->isFull === false;
    }

    private function reportClickHouse(ClickHouse $clickHouse, FindMissingTablesAction $findMissingTables): bool
    {
        $missing = [];

        $answers = $this->reportConnection('ClickHouse', function () use ($clickHouse, $findMissingTables, &$missing): void {
            $clickHouse->ping();
            $missing = $findMissingTables();
        });

        if ($missing === []) {
            return $answers;
        }

        $views = array_intersect($missing, FindMissingTablesAction::VIEWS);

        foreach (['Tables' => array_diff($missing, $views), 'Views' => $views] as $kind => $names) {
            if ($names !== []) {
                $this->components->twoColumnDetail("{$kind} in ClickHouse", '<fg=red>'.count($names).' missing</>');
                $this->line('  '.implode(', ', $names));
            }
        }

        $this->line('  Accepted events wait in the spool until these exist. Run php artisan migrate --force. If it says '
            .'"Nothing to migrate", take the steps for missing tables under "Restoring" in the guide.');

        // ClickHouse refuses events for a missing table, but not those that a missing view would have counted.
        if ($views !== []) {
            $this->line('  If a view was lost while drain ran, the events stored before drain noticed, within about a minute, are not '
                .'in the figures.');
        }

        return false;
    }

    private function reportAlerts(FindLastCheckAction $findLastCheck, FindOperatorAction $findOperator, MailService $mail): void
    {
        try {
            $check = $findLastCheck();
            $failed = AlertDelivery::query()->whereNull('user_id')->whereNotNull('failed_at')->latest('failed_at')->first();
        } catch (Throwable) {
            // What is wrong with PostgreSQL is said above. Otherwise its tables are missing.
            $this->components->twoColumnDetail('Alerts last checked', 'could not be read. After an upgrade run php artisan migrate --force');

            return;
        }

        $this->components->twoColumnDetail('Alerts last checked', $check->age);

        if ($failed?->failed_at !== null) {
            $this->components->twoColumnDetail('Last mail to the operator that was not delivered', $failed->failed_at->utc()->format('j F Y, H:i').' UTC');
        }

        if ($findOperator->isMistyped()) {
            $this->line('  LARADAR_OPERATOR_EMAIL is not an email address, so nobody is told about the health of this install.');
        } elseif ($findOperator() !== null && ! $mail->isOn()) {
            $this->line('  LARADAR_OPERATOR_EMAIL is set, but mail is off, so nothing is sent to it. See "Mail" in the guide.');
        }
    }

    private function reportConnection(string $server, Closure $ping): bool
    {
        try {
            $ping();
        } catch (Throwable $exception) {
            $this->components->twoColumnDetail($server, '<fg=red>does not answer</>');
            $this->line('  '.OutputFormatter::escape($exception->getMessage()));

            return false;
        }

        $this->components->twoColumnDetail($server, '<fg=green>answers</>');

        return true;
    }
}
