<?php

declare(strict_types=1);

namespace App\DTOs\Ingest;

/**
 * How long the drainer waits while it repairs a batch. Tests use shorter ones.
 */
final readonly class RepairPausesDto
{
    /**
     * @param  float  $betweenAnswers  seconds between the two answers that no statement is running. A single one can be
     *                                 wrong: after ClickHouse was frozen, an insert appeared 88 ms later, and after a
     *                                 client died its rows did after 320 ms
     * @param  non-empty-list<float>  $whileDeleting  seconds from one question to the next while ClickHouse deletes. The
     *                                                last is repeated
     * @param  float  $beforeAskingAgain  seconds before a statement counts as running. ClickHouse listed some for about 10 ms
     *                                    after it had answered them
     */
    public function __construct(
        public float $betweenAnswers = 3.0,
        public array $whileDeleting = [0.1, 0.2, 0.5, 1.0, 2.0, 5.0],
        public float $beforeAskingAgain = 0.05,
    ) {}
}
