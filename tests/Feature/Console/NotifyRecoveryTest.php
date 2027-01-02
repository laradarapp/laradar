<?php

declare(strict_types=1);

use App\Models\AlertDelivery;
use App\Models\AlertFinding;
use App\Models\AlertSetting;
use App\Models\Environment;
use App\Models\Team;
use App\Models\User;
use App\Services\ClickHouse\ClickHouse;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/** Enough to suspect, to confirm and tell, and to have nothing more to do. */
const ROUNDS = 3;

/**
 * Runs rounds of the notifier and dies by SIGKILL after one change: a statement that writes, a commit, or the handing over
 * of a mail, which is a line in a file here.
 */
function notifyUntilKilled(int $change, string $mails): never
{
    try {
        config(['database.default' => 'attempt']);
        app()->forgetInstance(ClickHouse::class);
        $changes = 0;
        $afterChange = function (string $what) use (&$changes, $change, $mails): void {
            if (++$changes === $change) {
                file_put_contents("{$mails}.killed", $what);
                posix_kill(posix_getpid(), SIGKILL);
            }
        };
        Event::listen(function (QueryExecuted $query) use ($afterChange): void {
            if (preg_match('/^\s*(insert|update|delete)/i', $query->sql) === 1) {
                $afterChange($query->sql);
            }
        });
        Event::listen(fn (TransactionCommitted $event) => $afterChange('commit'));
        notifyRounds($mails, fn () => $afterChange('mail'));
        $status = 0;
    } catch (Throwable) {
        $status = 99;
    }

    // Replaces this process without running a destructor.
    pcntl_exec('/bin/sh', ['-c', "exit {$status}"]);
    exit(98);
}

/**
 * @param  Closure(): mixed|null  $afterMail
 */
function notifyRounds(string $mails, ?Closure $afterMail = null): void
{
    mailTo(function (string $mail) use ($mails, $afterMail): void {
        preg_match('/^To: (\S+)/m', $mail, $to);
        file_put_contents($mails, "{$to[1]}\n", FILE_APPEND);
        $afterMail === null || $afterMail();
    });

    foreach (range(1, ROUNDS) as $round) {
        // Past the pause of a delivery that was claimed by one that died.
        test()->travel(6)->minutes();

        if (Artisan::call('laradar:notify --once') !== 0) {
            throw new RuntimeException('A round was not completed.');
        }
    }
}

it('tells everybody once wherever it is killed, and twice only between sending and marking', function (): void {
    $hour = freezeWithinHour();
    $uuid = (string) Str::uuid();
    File::ensureDirectoryExists($this->spoolPath());
    $recipients = ['maya@acme.example', 'sam@acme.example'];

    withCommittedRows(function () use ($hour, $uuid, $recipients): void {
        $kinds = [];

        for ($change = 1; true; $change++) {
            $this->travelTo($hour->addMinutes(30));
            $team = Team::factory()->create();
            $environment = Environment::factory()->for($team)->create(['uuid' => $uuid]);
            AlertSetting::factory()->create(['environment_id' => $environment->id, 'created_at' => now()->subDays(20), 'new_since' => now()->subDays(20)]);

            foreach ($recipients as $email) {
                $team->users()->attach($user = User::factory()->create(['email' => $email]), ['role' => 'member']);
                subscribe($user, $environment);
            }

            // The events stay the same.
            $change > 1 || storeRecords($environment, [recordAt($hour, 'exception', ['class' => 'Fault', 'file' => 'a.php', 'line' => 1])]);

            $mails = $this->spoolPath("mails-{$change}");
            $child = pcntl_fork();

            if ($child === 0) {
                notifyUntilKilled($change, $mails);
            }

            pcntl_waitpid($child, $status);
            $wasKilled = pcntl_wifsignaled($status) && pcntl_wtermsig($status) === SIGKILL;
            expect($wasKilled || (pcntl_wifexited($status) && pcntl_wexitstatus($status) === 0))
                ->toBeTrue("The notifier ended with wait status {$status} before change {$change}.");
            $killedAfter = $wasKilled ? file_get_contents("{$mails}.killed") : null;

            // PostgreSQL may take a moment to notice that the connection is gone, and its lock with it.
            $giveUpAt = microtime(true) + 5;

            while (DB::table('pg_locks')->where('locktype', 'advisory')->exists() && microtime(true) < $giveUpAt) {
                usleep(10_000);
            }

            notifyRounds($mails);

            $sent = array_count_values(file($mails, FILE_IGNORE_NEW_LINES));
            ksort($sent);
            expect(array_keys($sent))->toBe($recipients, "after change {$change}, {$killedAfter}")
                ->and(array_sum($sent))->toBe($killedAfter === 'mail' ? 3 : 2, "after change {$change}, {$killedAfter}")
                ->and(AlertFinding::sole()->settled_at)->not->toBeNull()
                ->and(AlertDelivery::query()->whereNotNull('sent_at')->count())->toBe(2);

            deleteCommittedRows();

            if (! $wasKilled) {
                break;
            }

            $kinds[$killedAfter] = ($kinds[$killedAfter] ?? 0) + 1;
        }

        expect($kinds['mail'])->toBe(2)->and($kinds['commit'])->toBeGreaterThan(5)->and(array_sum($kinds))->toBeGreaterThan(20);
    });
});
