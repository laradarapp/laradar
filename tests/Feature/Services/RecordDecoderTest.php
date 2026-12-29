<?php

declare(strict_types=1);

use App\DTOs\Events\RequestEventDto;
use App\DTOs\Events\UnreadableRecordException;
use App\Services\Spool\RecordDecoder;

beforeEach(function (): void {
    $this->environmentUuid = '0b8f7a52-6f0e-4c39-9d52-2f1f0a8f4c11';
    $this->sealedAt = 1_798_539_305_000_000;
    $this->record = json_decode(formatFixture('chunk-no-final-newline.ndjson'), true);

    $this->decodeLine = fn (string $line): ?RequestEventDto => app(RecordDecoder::class)
        ->decode($line, $this->environmentUuid, $this->sealedAt);

    $this->decode = fn (array $changes): ?RequestEventDto => ($this->decodeLine)(json_encode([...$this->record, ...$changes]));
});

it('decodes every record of the golden batch', function (): void {
    foreach (explode("\n", trim(formatFixture('batch.ndjson'))) as $line) {
        expect(($this->decodeLine)($line)->toRow())
            ->toBe(RequestEventDto::fromRecord($this->environmentUuid, json_decode($line, true))->toRow());
    }
});

it('refuses a line that is no JSON object, without quoting it', function (string $line): void {
    expect(fn () => ($this->decodeLine)($line))->toThrow(function (UnreadableRecordException $exception): void {
        expect($exception->getMessage())->toBe('The line is not a JSON object.');
    });
})->with(['{"a":"marker"', '"marker"', '5', 'null', "{\"a\":\"\xff\"}", fn (): string => str_repeat('[', 1_000).str_repeat(']', 1_000)]);

it('reads a line of 256 KB, and no more', function (): void {
    $length = strlen(json_encode([...$this->record, 'path' => '']));

    expect(($this->decode)(['path' => str_repeat('a', 262_144 - $length)]))->not->toBeNull()
        ->and(fn () => ($this->decode)(['path' => str_repeat('a', 262_145 - $length)]))
        ->toThrow(UnreadableRecordException::class, 'over 256 KB');
});

it('skips events of more than 90 days before the sealing', function (int|float|string $timestamp): void {
    expect(($this->decode)(['timestamp' => $timestamp]))->toBeNull();
})->with([
    'by a microsecond' => fn (): int => 1_798_539_305_000_000 - 90 * 86_400_000_000 - 1,
    '1970' => 0,
    'before 1970' => -500_000,
    'far below any column' => -1e30,
    'as text' => '5',
]);

it('refuses events of more than a day after the sealing', function (int|float|string $timestamp): void {
    expect(fn () => ($this->decode)(['timestamp' => $timestamp]))
        ->toThrow(UnreadableRecordException::class, 'more than a day ahead');
})->with([
    'by a microsecond' => fn (): int => 1_798_539_305_000_000 + 86_400_000_000 + 1,
    '2149' => 5_662_310_399_999_999,
    'far above any column' => 1e30,
    'as text' => '5662310399999999',
]);

it('keeps events of exactly 90 days before and a day after the sealing', function (int $offset): void {
    expect(($this->decode)(['timestamp' => $this->sealedAt + $offset])->timestamp)->toBe($this->sealedAt + $offset);
})->with([-90 * 86_400_000_000, 86_400_000_000, 0]);

it('sets a record of an unknown version aside even when it is old', function (): void {
    ($this->decode)(['v' => 2, 'timestamp' => 0]);
})->throws(UnreadableRecordException::class, 'unknown version or type');

it('judges the time as it was sent, not as its column limits it', function (): void {
    // Limited to its column, this time would be exactly the time of the sealing.
    $this->sealedAt = 0;

    expect(($this->decode)(['timestamp' => -90 * 86_400_000_000 - 1]))->toBeNull();
});
