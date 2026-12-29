<?php

declare(strict_types=1);

use App\Services\Spool\BatchReader;
use App\Services\Spool\SetAsideFile;
use App\Services\Spool\UnreadableBatchException;
use Illuminate\Support\Facades\Process;

beforeEach(function (): void {
    mkdir($this->spoolPath());

    $this->read = function (string $content, string $name = 'batch.gz'): array {
        file_put_contents($this->spoolPath($name), $content);

        return iterator_to_array(app(BatchReader::class)->lines($this->spoolPath($name)));
    };

    // The content of a .replay file.
    $this->replay = function (array ...$entries): string {
        $file = fopen('php://memory', 'w+b');

        foreach ($entries as [$line, $data]) {
            app(SetAsideFile::class)->append($file, $line, 'A reason.', $data);
        }

        return stream_get_contents($file, offset: 0);
    };
});

it('reads every line of the golden batch', function (): void {
    $lines = explode("\n", trim(formatFixture('batch.ndjson')));

    expect(($this->read)(formatFixture('batch.ndjson.gz')))->toBe(array_combine(range(1, 4), $lines));
});

it('skips empty lines and accepts a missing final newline', function (): void {
    expect(($this->read)(gzencode("\n{\"a\":1}\n\n\n{\"a\":2}")))->toBe([2 => '{"a":1}', 5 => '{"a":2}'])
        ->and(($this->read)(gzencode('')))->toBe([]);
});

it('reads lines longer than one read', function (): void {
    $lines = array_map(fn (): string => bin2hex(random_bytes(50_000)), range(1, 5));

    expect(array_values(($this->read)(gzencode(implode("\n", $lines)))))->toBe($lines);
});

it('reads a batch that ends exactly where a read ends', function (): void {
    // Without compression, the size of the gzip is the size of the content plus a constant.
    $overhead = strlen(gzencode(str_repeat('a', 8_000), 0)) - 8_000;
    $line = str_repeat('a', 8_192 - $overhead);
    $content = gzencode($line, 0);

    expect(strlen($content))->toBe(8_192)
        ->and(($this->read)($content))->toBe([1 => $line]);
});

it('refuses a damaged batch without quoting it', function (string $content): void {
    expect(fn () => ($this->read)($content))->toThrow(function (UnreadableBatchException $exception): void {
        expect($exception->getMessage())->toContain('damaged')->not->toContain('marker');
    });
})->with([
    'ends early' => fn (): string => substr(formatFixture('batch.ndjson.gz'), 0, -20),
    'ends before the checksum' => fn (): string => substr(formatFixture('batch.ndjson.gz'), 0, -8),
    'wrong checksum' => fn (): string => substr_replace(formatFixture('batch.ndjson.gz'), 'XXXX', -8, 4),
    'bytes after the end' => fn (): string => formatFixture('batch.ndjson.gz').'more',
    'not gzip' => 'marker',
    'empty file' => '',
]);

it('does not blame the batch for a file that cannot be read', function (string $path): void {
    mkdir($this->spoolPath('directory.gz'));

    expect(fn () => iterator_to_array(app(BatchReader::class)->lines($this->spoolPath($path))))
        ->toThrow(fn (RuntimeException $exception) => expect($exception::class)->toBe(RuntimeException::class));
})->with(['missing.gz', 'missing.replay', 'directory.gz']);

it('reads 16 MB of content, and no more', function (): void {
    $line = str_repeat('a', 1024 * 1024 - 1);
    $content = str_repeat("{$line}\n", 16);

    expect(($this->read)(gzencode($content)))->toHaveCount(16)
        ->and(fn () => ($this->read)(gzencode("{$content}\n")))
        ->toThrow(UnreadableBatchException::class, 'over 16 MB');
});

it('reads 100,000 lines, and no more', function (): void {
    expect(($this->read)(gzencode(str_repeat("a\n", 100_000))))->toHaveCount(100_000)
        ->and(fn () => ($this->read)(gzencode(str_repeat("a\n", 100_000).'a')))
        ->toThrow(UnreadableBatchException::class, 'more than 100,000 lines')
        ->and(fn () => ($this->read)(gzencode(str_repeat("\n", 100_001))))
        ->toThrow(UnreadableBatchException::class, 'more than 100,000 lines');
});

it('reads records that were set aside under their old line numbers', function (): void {
    expect(($this->read)(($this->replay)([7, "\xff\x00 not UTF-8"], [300, '{"a":1}']), 'batch.replay'))
        ->toBe([7 => "\xff\x00 not UTF-8", 300 => '{"a":1}']);
});

it('reads a whole batch that was set aside as a batch', function (): void {
    expect(($this->read)(($this->replay)([0, formatFixture('batch.ndjson.gz')]), 'batch.replay'))->toHaveCount(4)
        ->and(fn () => ($this->read)(($this->replay)([0, 'damaged']), 'batch.replay'))
        ->toThrow(UnreadableBatchException::class);
});

it('stays within 128 MB whatever a batch holds', function (Closure $content, string $expected): void {
    file_put_contents($this->spoolPath('batch.gz'), gzencode($content()));

    $script = <<<'PHP'
        require $argv[1];
        $longest = 0;
        try {
            foreach ((new App\Services\Spool\BatchReader(new App\Services\Spool\SetAsideFile))->lines($argv[2]) as $line) {
                $longest = max($longest, strlen($line));
            }
            echo $longest;
        } catch (App\Services\Spool\UnreadableBatchException $exception) {
            echo $exception->getMessage();
        }
        PHP;

    $result = Process::run([
        PHP_BINARY, '-d', 'memory_limit=128M', '-r', $script, base_path('vendor/autoload.php'), $this->spoolPath('batch.gz'),
    ]);

    expect($result->output())->toBe($expected)
        ->and($result->exitCode())->toBe(0);
})->with([
    '200 MB of zeros' => [fn (): string => str_repeat("\0", 200 * 1024 * 1024), 'The batch is over 16 MB when decompressed.'],
    '8 million short lines' => [fn (): string => str_repeat("a\n", 8 * 1024 * 1024), 'The batch has more than 100,000 lines.'],
    'one line of 16 MB' => [fn (): string => str_repeat('a', 16 * 1024 * 1024), (string) (16 * 1024 * 1024)],
]);
