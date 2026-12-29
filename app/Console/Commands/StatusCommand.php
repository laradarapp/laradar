<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\ClickHouse\ClickHouse;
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
#[Description('Show what waits in the spool, what is in quarantine, and whether both databases answer')]
final class StatusCommand extends Command
{
    /**
     * A backlog or a quarantine is reported but is not a failure of this command.
     */
    public function handle(SpoolStatus $spool, ClickHouse $clickHouse): int
    {
        // Each check runs whatever the others find.
        $results = [
            $this->reportSpool($spool),
            $this->reportConnection('ClickHouse', $clickHouse->ping(...)),
            $this->reportConnection('PostgreSQL', fn () => DB::select('select 1')),
        ];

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

        return true;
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
