<?php

declare(strict_types=1);

use App\Enums\AlertTrigger;
use App\Models\AlertDelivery;
use App\Models\AlertFinding;
use App\Models\AlertMessage;
use App\Models\Environment;
use App\Models\Team;
use App\Models\User;
use App\Services\ClickHouse\ClickHouse;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    $this->freezeSecond();
    $this->user = User::factory()->create();
    $this->environment = Environment::factory()->for(Team::factory()->withMember($this->user))->create();
    $this->find = fn (array $changes = []): AlertFinding => AlertFinding::factory()->create(['environment_id' => $this->environment->id, ...$changes]);

    $this->open = function (string $query = ''): array {
        $props = [];
        $this->actingAs($this->user)->get("/environments/{$this->environment->uuid}/alerts{$query}")->assertOk()
            ->assertInertia(function (AssertableInertia $page) use (&$props): void {
                $props = $page->component('Alerts/Index')->toArray()['props'];
            });

        return $props;
    };
});

it('lists what was confirmed, newest first, and nothing of another environment', function (): void {
    $old = ($this->find)(['confirmed_at' => now()->subHour(), 'subject' => 'old']);
    $new = ($this->find)(['confirmed_at' => now(), 'subject' => 'new', 'trigger' => AlertTrigger::FailedTask, 'data' => [
        'label' => 'prune', 'place' => '0 * * * *', 'count' => 2, 'group' => 'new',
    ]]);
    AlertFinding::factory()->suspected()->create(['environment_id' => $this->environment->id, 'subject' => 'suspected']);
    AlertFinding::factory()->create(['environment_id' => Environment::factory()->for($this->environment->team)]);
    AlertFinding::factory()->create(['environment_id' => null, 'trigger' => AlertTrigger::Install]);

    $props = ($this->open)();

    expect(array_column($props['table']['rows'], 'id'))->toBe([$new->id, $old->id])
        ->and($props['table'])->toMatchArray(['total' => 2, 'page' => 1, 'per_page' => 50])
        ->and($props['table']['rows'][0])->toMatchArray(['trigger' => 'failed_task', 'hour' => $new->hour->toJSON(), 'data' => $new->data])
        ->and($props['environment']['uuid'])->toBe($this->environment->uuid);
});

it('does not hand out the message of an exception', function (): void {
    ($this->find)(['data' => ['label' => 'Fault', 'place' => 'a.php:1', 'count' => 1, 'group' => 'x', 'message' => 'of customer 7']]);

    expect(json_encode(($this->open)()))->toContain('Fault')->not->toContain('customer 7');
});

it('has pages of fifty, and answers any other number with the first', function (string $query, int $page, int $rows): void {
    foreach (range(1, 51) as $number) {
        ($this->find)(['subject' => (string) $number]);
    }

    $props = ($this->open)($query);

    expect($props['table'])->toMatchArray(['page' => $page, 'total' => 51])
        ->and($props['table']['rows'])->toHaveCount($rows)
        ->and($props['query'])->toBe(['page' => $page]);
})->with([['', 1, 50], ['?page=2', 2, 1], ['?page=3', 1, 50], ['?page=-1', 1, 50], ['?page=x', 1, 50], ['?page[]=2', 1, 50], ['?page=99999999999999999999', 1, 50]]);

it('says who was told', function (?array $deliveries, bool $isSettled, ?string $told): void {
    $message = $deliveries === null ? null : AlertMessage::factory()->create(['environment_id' => $this->environment->id]);

    foreach ($deliveries ?? [] as $state) {
        AlertDelivery::factory()->for($message, 'message')->create($state === null ? [] : [$state => now()]);
    }

    ($this->find)(['message_id' => $message?->id, 'settled_at' => $isSettled ? now() : null]);

    expect(($this->open)()['table']['rows'][0]['told'])->toBe($told);
})->with([
    'nobody had asked' => [null, true, null],
    'not in a message yet' => [null, false, 'waiting'],
    'waiting' => [[null], true, 'waiting'],
    'one still waits' => [['failed_at', null], true, 'waiting'],
    'one was reached' => [['failed_at', null, 'sent_at'], true, 'sent'],
    'nobody was reached' => [['failed_at', 'failed_at'], true, 'failed'],
    'nobody may have it any more' => [[], true, null],
]);

it('says when everything was last checked', function (?int $secondsAgo, bool $isCurrent): void {
    $at = $secondsAgo === null ? null : now()->subSeconds($secondsAgo);
    DB::table('alert_notifier')->update(['completed_at' => $at, 'created_at' => now()]);

    expect(($this->open)()['checked'])->toBe(['at' => $at?->toJSON(), 'is_current' => $isCurrent]);
})->with(['never' => [null, false], 'ten minutes ago' => [600, true], 'longer ago' => [601, false]]);

it('opens while ClickHouse is away', function (): void {
    config(['laradar.clickhouse.port' => 1]);
    app()->forgetInstance(ClickHouse::class);
    ($this->find)();

    expect(($this->open)()['table']['total'])->toBe(1);
});

it('refuses somebody who is not in the team', function (): void {
    $this->actingAs(User::factory()->create())->get("/environments/{$this->environment->uuid}/alerts")->assertForbidden();
});
