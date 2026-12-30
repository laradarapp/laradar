<?php

declare(strict_types=1);

/*
 * What can be read off the files of the release without running a container.
 */

it('lets the web server pass on the largest batch', function (): void {
    preg_match('/^\s*max_size (\d+)([A-Za-z]*)$/m', file_get_contents(base_path('Caddyfile')), $size);

    // As Caddy reads them: MB is a million bytes, which would refuse batches that Laradar accepts.
    $units = ['' => 1, 'KB' => 1_000, 'MB' => 1_000 ** 2, 'KiB' => 1_024, 'MiB' => 1_024 ** 2];

    expect($size)->toHaveCount(3)
        ->and((int) $size[1] * $units[$size[2]])->toBeGreaterThanOrEqual(9 * 1_024 ** 2);
});

it('leaves everything in the build that the Dockerfile copies', function (): void {
    $ignored = array_filter(
        file(base_path('.dockerignore'), FILE_IGNORE_NEW_LINES),
        fn (string $line): bool => $line !== '' && ! str_starts_with($line, '#'),
    );
    preg_match_all('/^COPY (?!--from)(.+) \S+$/m', file_get_contents(base_path('Dockerfile')), $copies);
    $sources = array_map(fn (string $source): string => rtrim($source, '/'), explode(' ', implode(' ', $copies[1])));

    expect($sources)->toContain('.', 'Caddyfile', 'composer.lock', 'resources')
        // Exceptions would need more than the comparison below.
        ->and(preg_grep('/^!/', $ignored))->toBe([]);

    foreach ($sources as $source) {
        expect(file_exists(base_path($source)))->toBeTrue($source);

        foreach ($ignored as $pattern) {
            expect(fnmatch(str_replace('**/', '', $pattern), $source))->toBeFalse("{$source} is excluded by {$pattern}");
        }
    }
});
