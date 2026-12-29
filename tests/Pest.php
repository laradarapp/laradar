<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/**
 * The content of a sample file from the format specification in tests/Formats.
 */
function formatFixture(string $name): string
{
    return file_get_contents(base_path("tests/Formats/fixtures/{$name}"));
}
