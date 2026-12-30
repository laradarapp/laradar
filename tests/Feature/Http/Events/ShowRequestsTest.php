<?php

declare(strict_types=1);

use App\Models\Environment;
use App\Models\Team;
use App\Models\User;
use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\ClickHouseException;
use Illuminate\Support\Facades\Exceptions;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    $this->user = User::factory()->create();
    $this->environment = Environment::factory()->for(Team::factory()->withMember($this->user))->create();
    $this->url = "/environments/{$this->environment->uuid}/requests";
});

it('shows a member the drained requests, newest first', function (): void {
    $this->freezeTime();
    $this->acceptBatch(recentBatch(), $this->environment->uuid);
    $this->artisan('laradar:drain --once')->assertSuccessful();

    $this->actingAs($this->user)->get($this->url)->assertOk()->assertInertia(
        fn (AssertableInertia $page): AssertableInertia => $page
            ->component('Events/Requests')
            ->where('environment.uuid', $this->environment->uuid)
            ->where('team.id', $this->environment->team->id)
            ->has('requests', 4)
            ->where('requests.1.path', '')
            ->where('requests.3', [
                'execution_id' => json_decode(strtok(formatFixture('batch.ndjson'), "\n"), true)['execution_id'],
                'time' => now()->subMinute()->format('Y-m-d\TH:i:s.u\Z'),
                'method' => 'GET',
                'path' => '/products/{product}',
                'status' => 200,
                'duration' => 48213,
            ]),
    );
});

it('shows an empty list before the first request', function (): void {
    $this->actingAs($this->user)->get($this->url)
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('requests', []));
});

describe('when ClickHouse is unreachable', function (): void {
    beforeEach(function (): void {
        config(['laradar.clickhouse.port' => 1]);
        app()->forgetInstance(ClickHouse::class);
        Exceptions::fake();
    });

    it('does not show an empty list', function (): void {
        $this->actingAs($this->user)->get($this->url)->assertOk()->assertInertia(
            fn (AssertableInertia $page): AssertableInertia => $page
                ->component('Events/Requests')
                ->where('environment.uuid', $this->environment->uuid)
                ->where('requests', null),
        );

        Exceptions::assertReported(ClickHouseException::class);
    });

    it('still refuses a non-member', function (): void {
        $this->actingAs(User::factory()->create())->get($this->url)->assertForbidden();
    });
});
