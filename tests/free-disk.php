<?php

declare(strict_types=1);

namespace App\Services\Spool;

/**
 * Put before artisan in a process of its own, so that it does not depend on how full this machine's disk is. PHP prefers it
 * to its own function in this namespace. Tests in one process set $freeBytes of Tests\TestCase instead.
 */
function disk_free_space(string $directory): float
{
    return 1e12;
}
