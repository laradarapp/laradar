<?php

declare(strict_types=1);

use App\Actions\Events\FindUserNamesAction;
use App\Models\Environment;
use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\EventScope;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->environment = Environment::factory()->create();
    $this->find = fn (array $ids): array => app(FindUserNamesAction::class)(EventScope::forEnvironment($this->environment), $ids);
    $this->store = fn (array $rows) => app(ClickHouse::class)->insert('user_details', array_map(fn (array $row): array => [
        'environment_uuid' => $this->environment->uuid,
        'user_id' => $row[0],
        'name' => $row[1],
        'username' => $row[2],
        // As the drainer does, or ClickHouse keeps only the newest row of each user.
        'missing' => ($row[1] === '' ? 1 : 0) + ($row[2] === '' ? 2 : 0),
        'timestamp' => now()->subMinutes($row[3])->format('Y-m-d H:i:s.u'),
    ], $rows), Str::uuid7().':user_details');
});

it('takes the latest username that is not empty, and otherwise the latest name', function (): void {
    ($this->store)([
        ['1', 'Zoë Old', 'old@acme.test', 3], ['1', 'Zoë', 'new@acme.test', 2], ['1', '', '', 1],
        ['2', 'Tom Old', '', 3], ['2', 'Tom', '', 2], ['2', '', '', 1],
        ['3', '', '', 1],
        ['4', 'Not asked for', '', 1],
    ]);

    expect(($this->find)(['1', '2', '3', '5']))->toEqual(['1' => 'new@acme.test', '2' => 'Tom']);
});

it('finds an id whatever its characters', function (string $id): void {
    ($this->store)([[$id, 'Zoë', '', 1]]);

    expect(($this->find)([$id, 'other']))->toBe([$id => 'Zoë']);
})->with(["O'Bri\\en", '\\', "'", '"quoted"', "], ['x", "tab\tand\nline", 'Zoë 🙂', '{users:String}']);

it('reads nothing without ids', function (): void {
    config(['laradar.clickhouse.port' => 1]);
    app()->forgetInstance(ClickHouse::class);

    expect(($this->find)([]))->toBe([]);
});
