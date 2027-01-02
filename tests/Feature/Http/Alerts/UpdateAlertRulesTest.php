<?php

declare(strict_types=1);

use App\Actions\Alerts\EvaluateEnvironmentAction;
use App\Actions\Alerts\UpdateRulesAction;
use App\Actions\Alerts\UpdateSubscriptionAction;
use App\DTOs\Alerts\UpdateAlertRulesDto;
use App\Enums\AlertTrigger;
use App\Models\AlertFinding;
use App\Models\AlertRule;
use App\Models\AlertSetting;
use App\Models\Environment;
use App\Models\Team;
use App\Models\User;
use App\Services\ClickHouse\ClickHouse;
use Inertia\Testing\AssertableInertia;

/**
 * @param  array<string, array{is_on?: mixed, threshold?: mixed}>  $changes
 * @return array<string, array{is_on: mixed, threshold: mixed}> what the form sends when nothing else was changed
 */
function alertRules(array $changes = []): array
{
    $rules = [];

    foreach (AlertTrigger::ofEnvironments() as $trigger) {
        $rules[$trigger->value] = ['is_on' => true, 'threshold' => $trigger->defaultThreshold(), ...$changes[$trigger->value] ?? []];
    }

    return $rules;
}

beforeEach(function (): void {
    $this->freezeSecond();
    $this->user = User::factory()->create();
    $this->environment = Environment::factory()->for(Team::factory()->withMember($this->user))->create();
    $this->url = "/environments/{$this->environment->uuid}/alerts";
    $this->save = fn (array $changes = [], bool $includesMessages = false) => $this->actingAs($this->user)
        ->put($this->url, ['rules' => alertRules($changes), 'includes_messages' => $includesMessages]);
    $this->rule = fn (string $trigger): ?AlertRule => AlertRule::query()->where('trigger', $trigger)->first();
});

it('shows a member the defaults, and stores nothing by that', function (): void {
    $this->actingAs($this->user)->get("/environments/{$this->environment->uuid}/settings")->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('alerts', [
            'is_subscribed' => false,
            'is_mail_on' => false,
            'includes_messages' => false,
            'rules' => [
                ['trigger' => 'new_exception', 'is_on' => true, 'threshold' => 1],
                ['trigger' => 'failed_jobs', 'is_on' => true, 'threshold' => 10],
                ['trigger' => 'failed_task', 'is_on' => true, 'threshold' => 1],
                ['trigger' => 'server_errors', 'is_on' => true, 'threshold' => 5],
                ['trigger' => 'no_events', 'is_on' => true, 'threshold' => 24],
            ],
        ]));

    expect(array_sum(alertRows()))->toBe(0);
});

it('stores only what a member has changed, and from when it holds', function (): void {
    AlertSetting::factory()->create(['environment_id' => $this->environment->id, 'created_at' => $since = now()->subDays(3)]);

    ($this->save)(['failed_jobs' => ['threshold' => '50']], includesMessages: true)
        ->assertRedirect("/environments/{$this->environment->uuid}/settings")
        ->assertInertiaFlash('notice', 'What counts as a problem is saved.');

    expect(AlertRule::sole())->trigger->toBe(AlertTrigger::FailedJobs)->threshold->toBe(50)->is_on->toBeTrue()
        ->watched_since->toEqual($since->startOfSecond())->changed_at->toEqual(now())
        ->and(AlertSetting::sole()->includes_messages)->toBeTrue();

    // Saving the same again is no change.
    $this->travel(1)->hours();
    ($this->save)(['failed_jobs' => ['threshold' => 50]]);
    expect(AlertRule::sole()->changed_at)->toEqual(now()->subHour())
        ->and(AlertSetting::sole()->includes_messages)->toBeFalse();
});

it('watches anew from when a rule is switched on again', function (): void {
    ($this->save)(['failed_task' => ['threshold' => 2]]);
    $this->travel(1)->hours();
    ($this->save)(['failed_task' => ['is_on' => false, 'threshold' => 2]]);
    expect(($this->rule)('failed_task'))->is_on->toBeFalse()->changed_at->toEqual(now()->subHour());

    $this->travel(1)->hours();
    ($this->save)(['failed_task' => ['threshold' => 3]]);
    expect(($this->rule)('failed_task'))->is_on->toBeTrue()->threshold->toBe(3)->watched_since->toEqual(now())->changed_at->toBeNull();
});

it('ends what a rule had found when it is switched off, and nothing else', function (): void {
    $find = fn (AlertTrigger $trigger, array $changes = []) => AlertFinding::factory()->create([
        'environment_id' => $this->environment->id, 'trigger' => $trigger, 'subject' => '', ...$changes,
    ]);
    $silence = $find(AlertTrigger::NoEvents);
    $errors = $find(AlertTrigger::ServerErrors);
    $find(AlertTrigger::NoEvents, ['confirmed_at' => null, 'hour' => now()->subDay()]);
    $elsewhere = AlertFinding::factory()->create(['environment_id' => Environment::factory(), 'trigger' => AlertTrigger::NoEvents]);

    ($this->save)(['no_events' => ['is_on' => false]])->assertSessionHasNoErrors();

    expect($silence->fresh()->ended_at)->toEqual(now())
        ->and($errors->fresh()->ended_at)->toBeNull()
        ->and($elsewhere->fresh()->ended_at)->toBeNull()
        ->and(AlertFinding::count())->toBe(3);
});

it('takes each number within its range only', function (string $trigger, int $highest): void {
    foreach ([1, $highest] as $threshold) {
        ($this->save)([$trigger => ['threshold' => $threshold]])->assertSessionHasNoErrors();
        expect(($this->rule)($trigger)->threshold ?? 1)->toBe($threshold);
    }

    foreach ([0, $highest + 1, '1.5', 'many', null] as $threshold) {
        ($this->save)([$trigger => ['threshold' => $threshold]])->assertSessionHasErrors("rules.{$trigger}.threshold");
    }

    expect(($this->rule)($trigger)->threshold)->toBe($highest);
})->with([['new_exception', 10_000], ['failed_jobs', 1_000_000], ['failed_task', 1_000], ['server_errors', 100], ['no_events', 168]]);

it('refuses anything but the triggers of an environment', function (string $trigger): void {
    $this->actingAs($this->user)
        ->put($this->url, ['rules' => [...alertRules(), $trigger => ['is_on' => true, 'threshold' => 1]], 'includes_messages' => false])
        ->assertSessionHasErrors('rules');

    expect(AlertRule::count())->toBe(0);
})->with(['install', 'volcano']);

it('refuses a form that lacks a rule', function (): void {
    $this->actingAs($this->user)->put($this->url, ['rules' => ['failed_jobs' => ['is_on' => true, 'threshold' => 1]], 'includes_messages' => false])
        ->assertSessionHasErrors(['rules.no_events.is_on', 'rules.no_events.threshold']);
});

it('refuses somebody who is not in the team', function (): void {
    $this->actingAs(User::factory()->create())->put($this->url, ['rules' => alertRules(), 'includes_messages' => true])->assertForbidden();

    expect(array_sum(alertRows()))->toBe(0);
});

it('never waits for the notifier in a circle, nor for a deletion', function (bool $isDeleted): void {
    atTheSameMoment(function () use ($isDeleted): array {
        $user = User::factory()->create();
        $environment = Environment::factory()->for(Team::factory()->withMember($user))->create();
        AlertSetting::factory()->create(['environment_id' => $environment->id]);
        $own = fn (): Environment => Environment::findOrFail($environment->id);
        // Read before the lock, as by a request.
        $read = (new Environment)->forceFill(['id' => $environment->id, 'uuid' => $environment->uuid, 'team_id' => $environment->team_id]);

        return [$environment, [
            fn () => app(UpdateRulesAction::class)($read, new UpdateAlertRulesDto(alertRules(['failed_jobs' => ['threshold' => 3]]), true)),
            fn () => app(UpdateSubscriptionAction::class)($read, User::findOrFail($user->id), true),
            function () use ($read): void {
                app()->forgetInstance(ClickHouse::class);
                app(EvaluateEnvironmentAction::class)($read);
            },
            ...($isDeleted ? [fn () => $own()->delete()] : []),
        ]];
    }, function (array $results) use ($isDeleted): void {
        expect(array_unique($results))->toBe(['done'])
            ->and(Environment::count())->toBe($isDeleted ? 0 : 1);

        if (! $isDeleted) {
            expect(AlertRule::sole()->threshold)->toBe(3)->and(alertRows()['alert_subscriptions'])->toBe(1);
        }
    });
})->with(['saved and judged' => [false], 'deleted as well' => [true]]);
