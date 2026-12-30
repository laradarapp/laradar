<?php

declare(strict_types=1);

use App\Actions\Events\ListEventGroupsAction;
use App\DTOs\Events\TableQueryDto;
use App\DTOs\Events\UserDetailsDto;
use App\Enums\Period;
use App\Models\Environment;
use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\Definitions\UserDefinition;
use App\Services\ClickHouse\EventScope;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->travelTo(now()->setTime(12, 30, 30));
    $this->environment = Environment::factory()->create();

    // Each user sends this many requests, and causes as many exceptions.
    $this->store = fn (array $counts, ?Environment $environment = null) => storeEventGroups(
        ($environment ?? $this->environment)->uuid, eventDefinitions()['users'][1], $counts, fn (): DateTimeInterface => now(),
    );

    $this->name = fn (int $user, string $name, string $username, int $minutesAgo = 0, ?Environment $environment = null) => app(ClickHouse::class)->insert(
        'user_details',
        [[
            'environment_uuid' => ($environment ?? $this->environment)->uuid,
            'user_id' => (string) $user,
            'name' => $name,
            'username' => $username,
            'timestamp' => now()->subMinutes($minutesAgo)->format('Y-m-d H:i:s.u'),
        ]],
        Str::uuid7().':user_details',
    );

    $this->list = fn (array $query = [], Period $period = Period::Day, ?Environment $environment = null): array => app(ListEventGroupsAction::class)(
        EventScope::forEnvironment($environment ?? $this->environment),
        new UserDefinition,
        new TableQueryDto(...[
            'window' => $period->window(30), 'search' => '', 'sort' => 'total', 'descending' => true, 'page' => 1, ...$query,
        ]),
    );
});

it('lists each user once, under the latest name', function (Period $period): void {
    ($this->store)([7 => 3]);
    ($this->name)(7, 'Zoë Müller', 'zoe@example.com', minutesAgo: 1);
    // Arrives later, but is older.
    ($this->name)(7, 'Zoë Meier', 'meier@example.com', minutesAgo: 2);

    expect(($this->list)(period: $period))->toBe(['rows' => [[
        'group_hash' => md5('7'),
        'name' => 'Zoë Müller',
        'username' => 'zoe@example.com',
        'id' => '7',
        'total' => 3,
        'exceptions' => 3,
        'last_seen' => now()->format('Y-m-d H:i:s.u'),
    ]], 'total' => 1, 'page' => 1]);

    expect(($this->list)(['search' => 'meier'], $period)['total'])->toBe(0);
})->with([Period::Hour, Period::Day]);

it('searches and sorts by name across pages', function (): void {
    ($this->store)(array_combine(range(1, 60), range(60, 1)));

    foreach (range(1, 60) as $user) {
        $names[] = [
            'environment_uuid' => $this->environment->uuid,
            'user_id' => (string) $user,
            'name' => sprintf('Name %02d', $user * 7 % 61),
            'username' => "user{$user}@example.com",
            'timestamp' => now()->format('Y-m-d H:i:s.u'),
        ];
    }
    app(ClickHouse::class)->insert('user_details', $names, Str::uuid7().':user_details');

    $pages = array_map(
        fn (int $page): array => array_column(($this->list)(['sort' => 'name', 'descending' => false, 'page' => $page])['rows'], 'name'),
        [1, 2, 3],
    );

    expect(array_merge(...$pages))->toBe(array_map(fn (int $number): string => sprintf('Name %02d', $number), range(1, 60)))
        ->and(array_column(($this->list)(['search' => 'USER60@'])['rows'], 'id'))->toBe(['60'])
        ->and(array_column(($this->list)(['search' => 'name 07'])['rows'], 'id'))->toBe(['1']);
});

it('shows and finds the id of a user without a name', function (): void {
    ($this->store)([1207 => 2, 1301 => 1]);
    ($this->name)(1301, '', 'nameless@example.com');

    $rows = ($this->list)()['rows'];

    expect(array_column($rows, 'name'))->toBe(['1207', '1301'])
        ->and(array_column($rows, 'username'))->toBe(['', 'nameless@example.com'])
        ->and(array_column(($this->list)(['search' => '120'])['rows'], 'id'))->toBe(['1207']);
});

it('keeps the latest name and username that are not empty', function (): void {
    ($this->store)([7 => 3, 8 => 2, 9 => 1]);

    // As the drainer stores them, from the oldest to the newest.
    foreach ([
        [7, 'Zoë Meier', 'meier@example.com'],
        [7, 'Zoë Müller', 'zoe@example.com'],
        [7, '', ''],
        [8, 'Adam', 'adam@example.com'],
        [8, 'Adam Smith', ''],
        [8, '', 'smith@example.com'],
        [8, '', ''],
        [9, '', ''],
    ] as $second => [$user, $name, $username]) {
        app(ClickHouse::class)->insert('user_details', [UserDetailsDto::fromRecord($this->environment->uuid, [
            'v' => 1,
            'type' => 'user',
            'timestamp' => (int) now()->subMinute()->addSeconds($second)->getPreciseTimestamp(6),
            'id' => (string) $user,
            'name' => $name,
            'username' => $username,
        ], '')->toRow()], Str::uuid7().':user_details');
    }

    $names = fn (): array => array_map(
        fn (array $row): array => [$row['id'], $row['name'], $row['username']],
        ($this->list)()['rows'],
    );
    $expected = [['7', 'Zoë Müller', 'zoe@example.com'], ['8', 'Adam Smith', 'smith@example.com'], ['9', '9', '']];

    expect($names())->toBe($expected);

    // A merge removes the rows that were replaced.
    app(ClickHouse::class)->statement('OPTIMIZE TABLE user_details FINAL');

    expect($names())->toBe($expected);
});

it('keeps the names of the same id in two environments apart', function (): void {
    $other = Environment::factory()->create();
    $unnamed = Environment::factory()->create();

    foreach ([$this->environment, $other, $unnamed] as $environment) {
        ($this->store)([7 => 1], $environment);
    }

    ($this->name)(7, 'Zoë', 'zoe@example.com', minutesAgo: 1);
    ($this->name)(7, 'Adam', 'adam@example.com', environment: $other);

    $name = fn (Environment $environment): string => ($this->list)(environment: $environment)['rows'][0]['name'];

    expect($name($this->environment))->toBe('Zoë')
        ->and($name($other))->toBe('Adam')
        ->and($name($unnamed))->toBe('7')
        ->and(($this->list)(['search' => 'adam'])['total'])->toBe(0);
});
