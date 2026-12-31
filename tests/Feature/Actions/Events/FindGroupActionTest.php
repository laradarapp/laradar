<?php

declare(strict_types=1);

use App\Actions\Events\FindGroupAction;
use App\Models\Environment;
use App\Services\ClickHouse\Definitions\EventDefinition;
use App\Services\ClickHouse\Definitions\HasGroupPage;
use App\Services\ClickHouse\EventScope;

it('knows a group by its name, whenever it last had events', function (EventDefinition&HasGroupPage $definition, array $tables): void {
    $environment = Environment::factory()->create();
    storeEventGroups($environment->uuid, $tables, [3 => 2, 4 => 1], fn (int $number): DateTimeInterface => now()->subDays(20 + $number));

    $names = [
        'request' => ['method' => 'POST', 'route' => 'api.example.com/items/3'],
        'query' => ['query' => 'select 3', 'connection' => 'mysql'],
        'outgoing_request' => ['host' => '3.example.com'],
        'job' => ['job' => 'App\Jobs\J3', 'queue' => 'payments'],
        'exception' => ['exception' => 'App\Exceptions\E3', 'location' => 'app/Service.php:3'],
        'command' => ['command' => 'orders:command-3'],
        'scheduled_task' => ['task' => 'orders:task-3', 'schedule' => '0 3 * * *'],
        'mail' => ['mailable' => 'App\Mail\M3'],
        'notification' => ['notification' => 'App\Notifications\N3', 'channel' => 'slack'],
        'cache_event' => ['key' => 'key:3'],
    ];
    $find = fn (string $group): ?array => app(FindGroupAction::class)(EventScope::forEnvironment($environment), $definition, $group);

    expect($find(md5('3')))->toBe($names[$definition->source()])
        ->and($find(md5('5')))->toBeNull();
})->with('definitions with a group page');
