<?php

declare(strict_types=1);

use App\Actions\Events\FindUserAction;
use App\Models\Environment;
use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\ClickHouseException;
use App\Services\ClickHouse\Definitions\UserDefinition;
use App\Services\ClickHouse\EventScope;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->environment = Environment::factory()->create();
    $this->find = fn (string $id): ?array => app(FindUserAction::class)(
        EventScope::forEnvironment($this->environment), UserDefinition::hashOf($id),
    );
    $this->request = fn (string $id, int $daysAgo = 0) => app(ClickHouse::class)->insert('request_events', [[
        'environment_uuid' => $this->environment->uuid, 'group_hash' => md5('1'), 'user' => $id,
        'timestamp' => now()->subDays($daysAgo)->format('Y-m-d H:i:s.u'),
    ]], Str::uuid7().':request_events');
    $this->name = fn (string $id, array $names) => app(ClickHouse::class)->insert('user_details', array_map(fn (array $row, int $second): array => [
        'environment_uuid' => $this->environment->uuid, 'user_id' => $id, 'name' => $row[0], 'username' => $row[1],
        // As the drainer does, or ClickHouse keeps only the newest row of each user.
        'missing' => ($row[0] === '' ? 1 : 0) + ($row[1] === '' ? 2 : 0),
        'timestamp' => now()->subMinute()->addSeconds($second)->format('Y-m-d H:i:s.u'),
    ], $names, array_keys($names)), Str::uuid7().':user_details');
});

it('takes the latest name and username that are not empty', function (): void {
    ($this->request)('7');
    ($this->name)('7', [['Zoë Meier', 'meier@example.com'], ['Zoë Müller', ''], ['', 'zoe@example.com'], ['', '']]);

    expect(($this->find)('7'))->toBe(['id' => '7', 'name' => 'Zoë Müller', 'username' => 'zoe@example.com']);
});

it('calls a user without a name by the id', function (): void {
    ($this->request)('1207');
    ($this->request)('1301');
    ($this->name)('1301', [['', 'nameless@example.com']]);

    expect(($this->find)('1207'))->toBe(['id' => '1207', 'name' => '1207', 'username' => ''])
        ->and(($this->find)('1301'))->toBe(['id' => '1301', 'name' => '1301', 'username' => 'nameless@example.com']);
});

it('finds only users of whom an event is stored', function (): void {
    ($this->request)('7');
    ($this->name)('8', [['Adam', 'adam@example.com']]);

    expect(($this->find)('8'))->toBeNull()->and(($this->find)('9'))->toBeNull();
});

it('finds a user by an exception or by an event of long ago', function (): void {
    ($this->request)('7', daysAgo: 20);
    app(ClickHouse::class)->insert('exception_events', [[
        'environment_uuid' => $this->environment->uuid, 'group_hash' => md5('1'), 'user' => '8',
        'timestamp' => now()->format('Y-m-d H:i:s.u'),
    ]], Str::uuid7().':exception_events');

    expect(($this->find)('7')['id'])->toBe('7')->and(($this->find)('8')['id'])->toBe('8');
});

it('finds an id whatever its characters', function (string $id): void {
    ($this->request)($id);
    ($this->name)($id, [['Zoë', 'zoe@example.com']]);

    expect(($this->find)($id))->toBe(['id' => $id, 'name' => 'Zoë', 'username' => 'zoe@example.com']);
})->with([
    '0', 'Zoë/ü?#%', 'zoe@example.com', "O'Bri\\en \"x\"", "tab\tand\nline", '{user:String}',
    'one of 255 bytes' => str_repeat('é', 127).'x',
]);

it('fails instead of finding nobody when ClickHouse is unreachable', function (): void {
    config(['laradar.clickhouse.port' => 1]);
    app()->forgetInstance(ClickHouse::class);

    ($this->find)('7');
})->throws(ClickHouseException::class);
