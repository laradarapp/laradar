<?php

declare(strict_types=1);

use App\Services\Spool\SetAsideFile;

beforeEach(function (): void {
    mkdir($this->spoolPath());
    $this->path = $this->spoolPath('a_b.set-aside');

    $this->store = function (array ...$entries): void {
        $file = fopen($this->path, 'wb');

        foreach ($entries as $entry) {
            app(SetAsideFile::class)->append($file, ...$entry);
        }

        fclose($file);
    };
});

it('keeps the line, the reason and the exact bytes', function (): void {
    // Longer than one encoded piece, and not a multiple of it.
    $bytes = random_bytes(500_000);

    ($this->store)([7, 'Not "valid" JSON.', "\xff\x00\n"], [9, 'Too long.', $bytes]);

    expect(iterator_to_array(app(SetAsideFile::class)->entries($this->path)))->toBe([
        ['line' => 7, 'reason' => 'Not "valid" JSON.', 'data' => "\xff\x00\n"],
        ['line' => 9, 'reason' => 'Too long.', 'data' => $bytes],
    ])
        ->and(app(SetAsideFile::class)->lineNumbers($this->path))->toBe([7, 9])
        ->and(file($this->path)[0])->toBe('{"line":7,"reason":"Not \"valid\" JSON.","data":"/wAK"}'."\n");
});

it('knows how many bytes an entry takes', function (int $line, string $reason, string $data): void {
    ($this->store)([$line, $reason, $data]);

    expect(app(SetAsideFile::class)->entryBytes($line, $reason, $data))->toBe(filesize($this->path));
})->with([
    'no data' => [1, 'Empty.', ''],
    'one byte' => [7, 'Not "valid" JSON.', 'a'],
    'two bytes' => [99_999, 'Ünreadable.', 'ab'],
    'three bytes' => [3, 'A reason.', 'abc'],
    'several pieces' => [0, 'A reason.', str_repeat('a', 500_000)],
]);

it('stops at a file it cannot read instead of leaving entries out', function (string $damage): void {
    ($this->store)([7, 'A reason.', 'a']);
    file_put_contents($this->path, $damage, FILE_APPEND);

    expect(fn () => iterator_to_array(app(SetAsideFile::class)->entries($this->path)))
        ->toThrow(RuntimeException::class, 'is not a set-aside file');
})->with(['{"line":8,"reason":"A re', '{"line":8,"reason":"A reason."}', '{"line":8,"reason":"A reason.","data":"*"}', "\n"]);
