<?php

declare(strict_types=1);

use App\Services\ClickHouse\Definitions\HasGroupPage;

/**
 * Those of the shared definitions whose groups have a page of their own.
 */
dataset('definitions with a group page', array_filter(
    eventDefinitions(),
    fn (array $case): bool => $case[0] instanceof HasGroupPage,
));
