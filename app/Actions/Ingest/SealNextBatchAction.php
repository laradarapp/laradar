<?php

declare(strict_types=1);

namespace App\Actions\Ingest;

use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\ClickHouseException;
use App\Services\Spool\Spool;

/**
 * Use one instance for as long as a drainer runs: it remembers whose turn it was.
 */
final class SealNextBatchAction
{
    /**
     * With the limits on one batch, this keeps an insert within one block, at most 500,000 records, and within the
     * memory of a small ClickHouse: one of 2 GB can store five full batches of different queries, but not ten.
     */
    public const int BATCHES = 5;

    /**
     * When each environment had its last turn, as a growing number. Only in memory: no count depends on the order of
     * the batches, so a new drainer may begin without it.
     *
     * @var array<string, int>
     */
    private array $turns = [];

    private int $turn = 0;

    public function __construct(private readonly Spool $spool, private readonly ClickHouse $clickHouse) {}

    /**
     * Seals the waiting batches whose turn it is, and deletes those that are stored already. Only call this when nothing
     * is sealed: a batch has no receipt until its drain batch is finished.
     *
     * @return string|null the sealed directory, or null when nothing new is waiting
     *
     * @throws ClickHouseException when the receipts cannot be read. Nothing has been moved or deleted then
     */
    public function __invoke(): ?string
    {
        $waiting = $this->spool->waiting($this->turns);
        $this->forgetTurns($waiting);

        foreach (array_chunk($waiting, self::BATCHES) as $files) {
            $stored = $this->clickHouse->storedBatches(array_map($this->spool->identify(...), $files));
            $resent = array_values(array_filter(
                $files,
                fn (string $file): bool => in_array($this->spool->identify($file), $stored, true),
            ));

            if ($resent !== []) {
                $this->spool->discard($resent);
            }

            $new = array_values(array_diff($files, $resent));

            if ($new !== []) {
                $sealed = $this->spool->seal($new);

                foreach ($files as $file) {
                    $this->turns[$this->environmentOf($file)] = ++$this->turn;
                }

                return $sealed;
            }
        }

        return null;
    }

    /**
     * Keeps the memory small. An environment with nothing waiting is forgotten once its turn is longer ago than that of
     * everyone who waits. Forgotten sooner, one that sends its batches one at a time would be first every time.
     *
     * @param  list<string>  $waiting  in turns, so that it begins with one batch of each environment
     */
    private function forgetTurns(array $waiting): void
    {
        $environments = [];

        foreach ($waiting as $file) {
            $environmentUuid = $this->environmentOf($file);

            if (isset($environments[$environmentUuid])) {
                break;
            }

            $environments[$environmentUuid] = $this->turns[$environmentUuid] ?? 0;
        }

        $longestAgo = $environments === [] ? PHP_INT_MAX : min($environments);

        $this->turns = array_filter($this->turns, fn (int $turn): bool => $turn >= $longestAgo);
    }

    private function environmentOf(string $file): string
    {
        return $this->spool->identify($file)[0];
    }
}
