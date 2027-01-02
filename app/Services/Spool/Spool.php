<?php

declare(strict_types=1);

namespace App\Services\Spool;

use Closure;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * The directory that holds accepted batches until ClickHouse has them. The directories are the state:
 * there is no other record of progress, so a restarted drainer only has to look at them.
 *
 * Every change of state is one rename, one finished file or one deletion, followed by a sync of the directory.
 * Their order is what makes a kill at any moment safe. Names that start with a dot are unfinished writes.
 *
 * PHP's own warnings are silenced, because Laravel turns each into an exception that hides ours. Every result
 * is checked instead, and the exceptions name the operation and the path.
 */
final readonly class Spool
{
    /**
     * The free space that the drainer needs before it takes more, 256 MB. A full disk would stop it half-way through a drain
     * batch, again at every start, and everything behind would wait for a person.
     *
     * The most that one can write is 180 MB: for each of its five batches, whose files are on the disk already, four times
     * the 9 MB of a body (DrainSealedBatchAction::SET_ASIDE_FACTOR). The rest is for directories and markers.
     */
    public const int RESERVE_BYTES = 268_435_456;

    /**
     * The least free space with which a batch is accepted, 512 MB, however low the floor is set. Otherwise the batches that
     * wait could use up the drainer's reserve, and it would wait for space that only draining them frees. Twice the reserve,
     * because uploads that arrive together all pass the check before any of them is written.
     */
    public const int LEAST_FLOOR_BYTES = 2 * self::RESERVE_BYTES;

    private const array DIRECTORIES = [
        'tmp', 'incoming', 'sealing', 'sealed', 'replaying', 'quarantine', 'quarantine/records',
    ];

    // The web process and the drainer may run as different users of one group.
    private const int DIRECTORY_MODE = 0770;

    private const int SHARED_GROUP = 02000;

    private const int READ_BYTES = 65_536;

    private const int MAX_BODY_BYTES = 9 * 1024 * 1024;

    private const string BATCH = '.gz';

    private const string REPLAY = '.replay';

    private const string SET_ASIDE = '.set-aside';

    private const string STORED = '.stored';

    private const string REPLAY_REQUEST = 'replaying/request';

    // Limits the insert of a replay for the same reasons as SealNextBatchAction::BATCHES.
    private const int REPLAYS_PER_DRAIN_BATCH = 5;

    // The table whose marker says that everything is stored. It is always written and deleted last.
    private const string LAST_TABLE = 'ingest_receipts';

    /**
     * @param  Closure|null  $afterChange  for the tests that kill the drainer: called after every rename,
     *                                     finished write, new directory of a replay and deletion
     * @param  Closure|null  $freeBytes  for tests: what disk_free_space() would answer
     */
    public function __construct(
        private string $root,
        private int $minimumFreeBytes,
        private SetAsideFile $setAside = new SetAsideFile,
        private ?Closure $afterChange = null,
        private ?Closure $freeBytes = null,
    ) {}

    /**
     * Stores a batch in incoming/. Once this returns, the batch survives a power cut.
     *
     * @param  resource  $body
     *
     * @throws BodyTooLargeException
     * @throws HashMismatchException
     * @throws InsufficientSpaceException
     */
    public function accept(string $environmentUuid, string $batchId, string $contentHash, mixed $body): void
    {
        $this->createDirectories();
        $this->checkFreeSpace();

        $temporary = $this->path('tmp/'.Str::uuid7());
        $name = "{$environmentUuid}_{$batchId}".self::BATCH;

        try {
            $this->write($temporary, $body, $contentHash);

            if ($this->isQuarantined($name)) {
                // The copy in quarantine is as good as this one, and a replay stores it.
                $this->delete($temporary);
                $this->syncDirectory('tmp');

                return;
            }

            // Another process may have created incoming/ without having synced it yet.
            $this->sync($this->root);
            $this->rename($temporary, $this->path("incoming/{$name}"));
        } catch (Throwable $exception) {
            @unlink($temporary);

            throw $exception;
        }

        $this->syncDirectory('incoming');
    }

    /**
     * Allows one drainer per spool. The lock is held until the handle is closed or its process ends.
     *
     * @return resource|null the handle, or null when another process holds the lock
     */
    public function lock(): mixed
    {
        $this->createDirectories();

        $path = $this->path('drainer.lock');
        $handle = @fopen($path, 'cb');

        if ($handle === false) {
            throw new RuntimeException("Could not open {$path}.");
        }

        if (@flock($handle, LOCK_EX | LOCK_NB, $isHeldElsewhere)) {
            return $handle;
        }

        fclose($handle);

        return $isHeldElsewhere === 1 ? null : throw new RuntimeException("Could not lock {$path}.");
    }

    /**
     * Returns what an interrupted drainer had claimed but not sealed. Call this once at start-up, with the lock.
     */
    public function recover(): void
    {
        $this->createDirectories();
        $this->syncChangesOfKilledDrainer();

        foreach ($this->files($this->path('sealing')) as $file) {
            $this->rename($file, $this->path('incoming/'.basename($file)));
        }

        $this->syncDirectory('incoming');
        $this->syncDirectory('sealing');

        // Never to incoming/: their batches have receipts already, so they would be deleted as resends.
        foreach (array_filter($this->files($this->path('replaying')), is_dir(...)) as $directory) {
            foreach ($this->files($directory) as $file) {
                $this->rename($file, $this->path('quarantine/records/'.basename($file, self::REPLAY).self::SET_ASIDE));
            }

            $this->syncDirectory('quarantine/records');
            $this->sync($directory);
            $this->removeDirectory($directory);
            $this->syncDirectory('replaying');
        }
    }

    /**
     * A batch that is part of a quarantined drain batch is passed over: some of its rows may be stored already,
     * and it has no receipt until that drain batch is replayed.
     *
     * @param  array<string, int>  $turns  when each environment had its last turn, as a growing number. See inTurns()
     * @return list<string> the batches in incoming/ that can be claimed, in the order in which to claim them
     */
    public function waiting(array $turns = []): array
    {
        $this->createDirectories();

        $quarantined = array_merge(...array_map($this->files(...), $this->quarantinedBatches()));
        $passedOver = array_flip(array_map(basename(...), $quarantined));

        $waiting = array_values(array_filter(
            $this->files($this->path('incoming')),
            fn (string $file): bool => ! isset($passedOver[basename($file)]),
        ));

        return $this->inTurns($waiting, $turns);
    }

    /**
     * Deletes waiting batches. Only call this for those whose receipt was read from ClickHouse.
     *
     * @param  list<string>  $files
     */
    public function discard(array $files): void
    {
        foreach ($files as $file) {
            $this->delete($file);
        }

        $this->syncDirectory('incoming');
    }

    /**
     * Seals waiting batches together under a new id. The set of files never changes afterwards, because
     * ClickHouse discards different rows sent under a known id.
     *
     * @param  list<string>  $files
     * @return string the sealed directory
     */
    public function seal(array $files): string
    {
        $this->createDirectories();

        if ($this->files($this->path('sealing')) !== []) {
            throw new RuntimeException("{$this->path('sealing')} is not empty.");
        }

        // Another process may have created sealing/ and sealed/ without having synced them yet.
        $this->sync($this->root);

        foreach ($files as $file) {
            $this->rename($file, $this->path('sealing/'.basename($file)));
        }

        $this->syncDirectory('sealing');
        $this->syncDirectory('incoming');

        $sealed = $this->path('sealed/'.Str::uuid7());

        $this->rename($this->path('sealing'), $sealed);
        $this->syncDirectory('sealed');
        $this->sync($this->root);

        return $sealed;
    }

    /**
     * @return string|null the oldest sealed directory
     */
    public function nextSealed(): ?string
    {
        $this->createDirectories();

        return $this->files($this->path('sealed'))[0] ?? null;
    }

    /**
     * @return list<string> the batches of a sealed directory
     */
    public function sources(string $sealed): array
    {
        return array_values(array_filter(
            $this->files($sealed),
            fn (string $file): bool => str_ends_with($file, self::BATCH) || str_ends_with($file, self::REPLAY),
        ));
    }

    /**
     * Reads who sent a batch, and its id, from its name. Ingest took the environment from the token.
     *
     * @return array{string, string} the environment UUID and the batch id
     */
    public function identify(string $file): array
    {
        $name = basename($file);
        $parts = explode('_', strstr($name, '.', before_needle: true) ?: $name);

        if (count($parts) !== 2 || ! Str::isUuid($parts[0]) || ! Str::isUuid($parts[1])) {
            throw new RuntimeException("{$file} is not named after an environment and a batch.");
        }

        return $parts;
    }

    /**
     * @return string|null the file that says which lines of a source are left out of the inserts
     */
    public function decision(string $source): ?string
    {
        $path = $this->decisionPath($source);

        return is_file($path) ? $path : null;
    }

    /**
     * Writes the final decision for a source, unless there is nothing to set aside. When the entries throw,
     * only an unfinished file is left, and the next call replaces it.
     *
     * @param  iterable<array{line: int, reason: string, data: string}>  $entries
     */
    public function decide(string $source, iterable $entries): void
    {
        $path = $this->decisionPath($source);
        $file = null;

        foreach ($entries as ['line' => $line, 'reason' => $reason, 'data' => $data]) {
            $file ??= $this->createFile($path);
            $this->setAside->append($file, $line, $reason, $data);
        }

        if ($file !== null) {
            $this->finishFile($file, $path);
        }
    }

    /**
     * Records that every row of a table is in ClickHouse.
     */
    public function markStored(string $sealed, string $table): void
    {
        $path = "{$sealed}/{$table}".self::STORED;

        $this->finishFile($this->createFile($path), $path);
    }

    public function isStored(string $sealed, string $table): bool
    {
        return is_file("{$sealed}/{$table}".self::STORED);
    }

    /**
     * Deletes a sealed directory. Only call this once ClickHouse has all of its rows and receipts.
     *
     * Do not reorder this. The set-aside files are safely elsewhere before the batches they came from go, and
     * the marker that says "finished" goes last, or a killed drainer would insert what is left once more.
     */
    public function finish(string $sealed): void
    {
        foreach ($this->filesEndingWith($sealed, self::SET_ASIDE) as $file) {
            $this->rename($file, $this->path('quarantine/records/'.basename($file)));
        }

        // Even with nothing to move: a drainer killed after a move had not synced it.
        $this->syncDirectory('quarantine/records');
        $this->sync($sealed);

        foreach ([...$this->sources($sealed), ...$this->unfinishedFiles($sealed)] as $file) {
            $this->delete($file);
        }

        $this->sync($sealed);

        $last = "{$sealed}/".self::LAST_TABLE.self::STORED;

        foreach (array_diff($this->filesEndingWith($sealed, self::STORED), [$last]) as $file) {
            $this->delete($file);
        }

        $this->delete($last);
        $this->removeDirectory($sealed);
        $this->syncDirectory('sealed');
    }

    /**
     * Puts a sealed directory that ClickHouse refuses out of the way, whole and unchanged. Splitting it would
     * need new ids for rows that may be stored already.
     */
    public function quarantine(string $sealed): void
    {
        $this->rename($sealed, $this->path('quarantine/'.basename($sealed)));
        $this->syncDirectory('quarantine');
        $this->syncDirectory('sealed');
    }

    /**
     * Asks the drainer to try everything in quarantine again. This needs no lock.
     */
    public function requestReplay(): void
    {
        $this->createDirectories();

        $path = $this->path(self::REPLAY_REQUEST);

        $this->finishFile($this->createFile($path), $path);
    }

    public function isReplayRequested(): bool
    {
        $this->createDirectories();

        return is_file($this->path(self::REPLAY_REQUEST));
    }

    /**
     * Ask this before sealing anything, and never before finishing what is sealed.
     */
    public function hasRoomToDrain(): bool
    {
        $this->createDirectories();

        return $this->freeBytes() >= self::RESERVE_BYTES;
    }

    /**
     * Seals everything in quarantine again. Nothing goes through incoming/, where the receipts of these batches
     * would make them look like resends.
     *
     * The request is deleted last, so a kill at any moment repeats it for what is still in quarantine.
     *
     * @return list<string> the directories sealed under a new id, of which nothing was ever sent. The others keep theirs,
     *                      and some of their rows may be stored
     */
    public function replayQuarantined(): array
    {
        $new = [];

        foreach ($this->quarantinedBatches() as $directory) {
            $this->rename($directory, $this->path('sealed/'.basename($directory)));
        }

        $this->syncDirectory('sealed');
        $this->syncDirectory('quarantine');

        foreach (array_chunk($this->filesEndingWith($this->path('quarantine/records'), self::SET_ASIDE), self::REPLAYS_PER_DRAIN_BATCH) as $files) {
            $new[] = $this->sealReplay($files);
        }

        $this->delete($this->path(self::REPLAY_REQUEST));
        $this->syncDirectory('replaying');

        return $new;
    }

    /**
     * @return list<string> the full paths of everything in a directory, by name
     */
    public function files(string $directory): array
    {
        return array_values(array_filter(
            $this->entries($directory),
            fn (string $file): bool => ! str_starts_with(basename($file), '.'),
        ));
    }

    /**
     * Seals set-aside files together under a new id, because these rows were never sent under an earlier one.
     *
     * @param  list<string>  $files
     * @return string the sealed directory
     */
    private function sealReplay(array $files): string
    {
        $id = (string) Str::uuid7();
        $replaying = $this->path("replaying/{$id}");

        $this->createDirectory($replaying);
        $this->changed();
        $this->syncDirectory('replaying');

        foreach ($files as $file) {
            $this->rename($file, "{$replaying}/".basename($file, self::SET_ASIDE).self::REPLAY);
        }

        $this->sync($replaying);
        $this->syncDirectory('quarantine/records');

        $sealed = $this->path("sealed/{$id}");

        $this->rename($replaying, $sealed);
        $this->syncDirectory('sealed');
        $this->syncDirectory('replaying');

        return $sealed;
    }

    /**
     * Puts one batch of each environment first, then a second of each, and so on. Within an environment they go by
     * their id, which starts with a time.
     *
     * The environment whose last turn is longest ago comes first, and before it those that had none. So however much the
     * others have waiting, an environment waits at most until each of them has had about one turn.
     *
     * Among those without a turn it counts when Laradar received the batch that is their next, because the sender chooses
     * the id. Renames keep that time, so after a kill the same files are in the same order.
     *
     * @param  list<string>  $files
     * @param  array<string, int>  $turns
     * @return list<string>
     */
    private function inTurns(array $files, array $turns): array
    {
        // All begin with the directory and the environment, so this sorts the batches of each environment by their id.
        sort($files, SORT_STRING);

        $queues = [];

        foreach ($files as $file) {
            $queues[strstr(basename($file), '_', before_needle: true)][] = $file;
        }

        $next = [];

        foreach ($queues as $environmentUuid => $queue) {
            $next[$environmentUuid] = [$turns[$environmentUuid] ?? 0, @filemtime($queue[0]), strrchr($queue[0], '_')];
        }

        uksort($queues, fn (string $a, string $b): int => $next[$a] <=> $next[$b]);

        $inTurns = [];

        for ($turn = 0; $queues !== []; $turn++) {
            foreach ($queues as $environmentUuid => $queue) {
                if (isset($queue[$turn])) {
                    $inTurns[] = $queue[$turn];
                } else {
                    unset($queues[$environmentUuid]);
                }
            }
        }

        return $inTurns;
    }

    /**
     * Safe beside the drainer: a batch that leaves quarantine at this moment is not found, so its resend is kept
     * and later recognised by its receipt.
     */
    private function isQuarantined(string $name): bool
    {
        return array_any(
            $this->quarantinedBatches(),
            fn (string $directory): bool => is_file("{$directory}/{$name}"),
        );
    }

    /**
     * @return list<string> the drain batches in quarantine, without the records that were set aside one by one
     */
    private function quarantinedBatches(): array
    {
        return array_values(array_filter(
            $this->files($this->path('quarantine')),
            fn (string $path): bool => is_dir($path) && Str::isUuid(basename($path)),
        ));
    }

    /**
     * @return list<string>
     */
    private function unfinishedFiles(string $directory): array
    {
        return array_values(array_filter(
            $this->entries($directory),
            fn (string $file): bool => str_starts_with(basename($file), '.'),
        ));
    }

    /**
     * @return list<string>
     */
    private function filesEndingWith(string $directory, string $suffix): array
    {
        return array_values(array_filter(
            $this->files($directory),
            fn (string $file): bool => str_ends_with($file, $suffix),
        ));
    }

    /**
     * @return list<string>
     */
    private function entries(string $directory): array
    {
        $names = @scandir($directory);

        if ($names === false) {
            throw new RuntimeException("Could not read {$directory}.");
        }

        return array_map(
            fn (string $name): string => "{$directory}/{$name}",
            array_values(array_diff($names, ['.', '..'])),
        );
    }

    /**
     * A drainer that was killed between a change and its sync leaves a change that a power cut could still undo.
     * Everything after this start relies on it, so it has to be on disk first.
     *
     * The order is fixed, so for two moves the source is synced before the destination: sealed/D to quarantine/D,
     * and quarantine/records/S.set-aside to replaying/E/S.replay. That is only safe on a filesystem that commits a
     * rename atomically, as ext4 and XFS do. On any other, a power cut between the two syncs could lose the file.
     */
    private function syncChangesOfKilledDrainer(): void
    {
        $this->sync($this->root);

        foreach (['sealed', 'quarantine', 'quarantine/records', 'replaying'] as $name) {
            $this->syncDirectory($name);
        }

        foreach ($this->files($this->path('sealed')) as $sealed) {
            $this->sync($sealed);
        }
    }

    private function checkFreeSpace(): void
    {
        if ($this->freeBytes() < max($this->minimumFreeBytes, self::LEAST_FLOOR_BYTES)) {
            throw new InsufficientSpaceException("Too little free space for {$this->root}.");
        }
    }

    private function freeBytes(): float
    {
        $free = $this->freeBytes === null ? @disk_free_space($this->root) : ($this->freeBytes)();

        return $free === false ? throw new RuntimeException("Could not read the free space of {$this->root}.") : $free;
    }

    /**
     * @param  resource  $body
     */
    private function write(string $path, mixed $body, string $contentHash): void
    {
        $file = @fopen($path, 'xb');

        if ($file === false) {
            throw new RuntimeException("Could not create {$path}.");
        }

        try {
            $hash = hash_init('sha256');
            $size = 0;

            while (! feof($body)) {
                $bytes = @fread($body, self::READ_BYTES);

                if ($bytes === false) {
                    throw new RuntimeException('Could not read the request body.');
                }

                $size += strlen($bytes);

                if ($size > self::MAX_BODY_BYTES) {
                    throw new BodyTooLargeException('The body is over the size limit.');
                }

                hash_update($hash, $bytes);

                if (@fwrite($file, $bytes) !== strlen($bytes)) {
                    throw new RuntimeException("Could not write every byte to {$path}.");
                }
            }

            if (! hash_equals($contentHash, hash_final($hash))) {
                throw new HashMismatchException('The body does not match its hash.');
            }

            if (! @fflush($file) || ! @fsync($file)) {
                throw new RuntimeException("Could not sync {$path}.");
            }
        } finally {
            fclose($file);
        }
    }

    /**
     * Without syncing the root, a power cut could lose a new incoming/ together with its batches.
     */
    private function createDirectories(): void
    {
        $missing = array_filter(self::DIRECTORIES, fn (string $name): bool => ! is_dir($this->path($name)));

        if ($missing === []) {
            return;
        }

        if (! is_dir($this->root)) {
            $this->createDirectory($this->root);
            $this->sync(dirname($this->root));
        }

        foreach ($missing as $name) {
            $this->createDirectory($this->path($name));
            $this->sync(dirname($this->path($name)));
        }
    }

    private function createDirectory(string $path): void
    {
        // Another process may create it at the same moment.
        if (! @mkdir($path, self::DIRECTORY_MODE) && ! is_dir($path)) {
            throw new RuntimeException("Could not create {$path}.");
        }

        // mkdir() is subject to the umask. With the setgid bit of the directory above, where it has one, everything inside
        // belongs to the group that the web process and the drainer share, whichever of them makes it. chmod() would take it away.
        @chmod($path, self::DIRECTORY_MODE | (@fileperms(dirname($path)) & self::SHARED_GROUP));
    }

    /**
     * @return resource an empty temporary file, for finishFile()
     */
    private function createFile(string $path): mixed
    {
        $temporary = $this->temporaryPath($path);

        return @fopen($temporary, 'wb') ?: throw new RuntimeException("Could not create {$temporary}.");
    }

    /**
     * Puts a written file in its place, complete or not at all.
     *
     * @param  resource  $file
     */
    private function finishFile(mixed $file, string $path): void
    {
        $temporary = $this->temporaryPath($path);

        if (! @fflush($file) || ! @fsync($file) || ! @fclose($file)) {
            throw new RuntimeException("Could not sync {$temporary}.");
        }

        $this->changed();

        $this->rename($temporary, $path);
        $this->sync(dirname($path));
    }

    private function decisionPath(string $source): string
    {
        return dirname($source).'/'.strstr(basename($source), '.', before_needle: true).self::SET_ASIDE;
    }

    private function temporaryPath(string $path): string
    {
        return dirname($path).'/.'.basename($path).'.tmp';
    }

    private function rename(string $from, string $to): void
    {
        if (! @rename($from, $to)) {
            throw new RuntimeException("Could not move {$from} to {$to}.");
        }

        $this->changed();
    }

    private function delete(string $file): void
    {
        if (! @unlink($file)) {
            throw new RuntimeException("Could not delete {$file}.");
        }

        $this->changed();
    }

    private function removeDirectory(string $directory): void
    {
        if (! @rmdir($directory)) {
            throw new RuntimeException("Could not delete {$directory}.");
        }

        $this->changed();
    }

    private function changed(): void
    {
        if ($this->afterChange !== null) {
            ($this->afterChange)();
        }
    }

    private function syncDirectory(string $name): void
    {
        $this->sync($this->path($name));
    }

    private function sync(string $directory): void
    {
        $handle = @fopen($directory, 'rb');

        if ($handle === false || ! @fsync($handle)) {
            throw new RuntimeException("Could not sync {$directory}.");
        }

        fclose($handle);
    }

    private function path(string $name): string
    {
        return "{$this->root}/{$name}";
    }
}
