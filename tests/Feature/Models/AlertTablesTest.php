<?php

declare(strict_types=1);

use App\Enums\AlertTrigger;
use App\Models\AlertDelivery;
use App\Models\AlertFinding;
use App\Models\AlertMessage;
use App\Models\Environment;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

it('keeps one finding for each subject and hour, also for the install', function (?Closure $environment): void {
    $environmentId = $environment === null ? null : $environment()->id;
    $attributes = ['environment_id' => $environmentId, 'subject' => 'one', 'hour' => '2027-01-02 10:00:00'];
    AlertFinding::factory()->create($attributes);
    AlertFinding::factory()->create([...$attributes, 'hour' => '2027-01-02 11:00:00']);
    AlertFinding::factory()->create([...$attributes, 'trigger' => AlertTrigger::FailedTask]);

    expect(fn () => DB::transaction(fn () => AlertFinding::factory()->create($attributes)))->toThrow(UniqueConstraintViolationException::class)
        ->and(AlertFinding::count())->toBe(3);
})->with(['environment' => [fn (): Environment => Environment::factory()->create()], 'install' => [null]]);

it('keeps one delivery of a message for each person, also for the operator', function (?Closure $user): void {
    $attributes = ['message_id' => AlertMessage::factory()->create()->id, 'user_id' => $user === null ? null : $user()->id];
    AlertDelivery::factory()->create($attributes);

    expect(fn () => DB::transaction(fn () => AlertDelivery::factory()->create($attributes)))->toThrow(UniqueConstraintViolationException::class);
})->with(['person' => [fn (): User => User::factory()->create()], 'operator' => [null]]);

it('starts with one row for the notifier, which has not run', function (): void {
    expect(DB::table('alert_notifier')->get())->toHaveCount(1)
        ->and(DB::table('alert_notifier')->first())->toMatchArray(['id' => 1, 'ran_at' => null, 'completed_at' => null, 'behind_at' => null]);
});

it('takes everything along with an environment, a team or a user', function (string $what, array $left): void {
    $user = User::factory()->create();
    storeAlerts($environment = Environment::factory()->create(), $user);
    storeAlerts(Environment::factory()->create(), User::factory()->create());
    expect(alertRows())->toBe(array_fill_keys(array_keys($left), 2));

    match ($what) {
        'environment' => $environment->delete(),
        'team' => [$environment->team->environments()->delete(), $environment->team->delete()],
        'user' => $user->delete(),
    };

    expect(alertRows())->toBe($left);
})->with([
    'environment' => ['environment', [
        'alert_settings' => 1, 'alert_rules' => 1, 'alert_subscriptions' => 1, 'alert_findings' => 1, 'alert_messages' => 1, 'alert_deliveries' => 1,
    ]],
    'team' => ['team', [
        'alert_settings' => 1, 'alert_rules' => 1, 'alert_subscriptions' => 1, 'alert_findings' => 1, 'alert_messages' => 1, 'alert_deliveries' => 1,
    ]],
    'user' => ['user', [
        'alert_settings' => 2, 'alert_rules' => 2, 'alert_subscriptions' => 1, 'alert_findings' => 2, 'alert_messages' => 2, 'alert_deliveries' => 1,
    ]],
]);

it('keeps a finding whose message goes', function (): void {
    $message = AlertMessage::factory()->create();
    $finding = AlertFinding::factory()->settled($message)->create(['environment_id' => $message->environment_id]);

    $message->delete();

    expect($finding->fresh())->message_id->toBeNull()->settled_at->not->toBeNull();
});

it('has a default within the range of each trigger', function (AlertTrigger $trigger): void {
    expect($trigger->defaultThreshold())->toBeGreaterThanOrEqual(1)->toBeLessThanOrEqual($trigger->highestThreshold())
        // The column of the table.
        ->and(strlen($trigger->value))->toBeLessThanOrEqual(32);
})->with(AlertTrigger::ofEnvironments());
