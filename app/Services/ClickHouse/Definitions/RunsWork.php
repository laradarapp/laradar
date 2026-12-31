<?php

declare(strict_types=1);

namespace App\Services\ClickHouse\Definitions;

/**
 * An event type that is an execution: queries, outgoing requests and the like say its type and name as what ran them.
 */
interface RunsWork
{
    public function executionType(): string;

    /**
     * @return string SQL that makes the name from the labels of a group in the summary, as the beacon writes it: without the
     *                domain of a request, the queue of a job and the schedule of a task
     */
    public function executionName(): string;
}
