<?php

declare(strict_types=1);

namespace App\DTOs\Events;

/**
 * Which rows of an event table to show.
 */
final readonly class TableQueryDto
{
    /**
     * @param  string  $search  text to look for, or empty for every row
     * @param  string  $sort  one of the definition's columns
     * @param  int  $page  counted from 1
     */
    public function __construct(
        public WindowDto $window,
        public string $search,
        public string $sort,
        public bool $descending,
        public int $page,
    ) {}
}
