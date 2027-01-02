<?php

declare(strict_types=1);

use App\Actions\Alerts\ComposeMessageAction;
use App\Actions\Alerts\DeleteSubscriptionsAction;
use App\Actions\Alerts\DeliverMessagesAction;
use App\Actions\Teams\RemoveMemberAction;
use App\Enums\AlertTrigger;
use App\Enums\TeamRole;
use App\Mail\BrandedMail;
use App\Models\AlertDelivery;
use App\Models\AlertFinding;
use App\Models\AlertMessage;
use App\Models\AlertSetting;
use App\Models\Environment;
use App\Models\Team;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;

beforeEach(function (): void {
    $this->freezeSecond();
    mailOn();
    $this->user = User::factory()->create();
    $this->team = Team::factory()->withMember(User::factory()->create(), TeamRole::Owner)->withMember($this->user)->create();
    $this->environment = Environment::factory()->for($this->team)->create();
    subscribe($this->user, $this->environment);

    $this->find = fn (array $changes = []): AlertFinding => AlertFinding::factory()->create(['environment_id' => $this->environment->id, ...$changes]);
    $this->compose = fn (?Environment $environment = null) => app(ComposeMessageAction::class)(($environment ?? $this->environment)->id);
    $this->deliver = fn () => app(DeliverMessagesAction::class)(fn (): bool => false);
    $this->tell = function (): void {
        ($this->compose)();
        ($this->deliver)();
    };
    // What the mail server does from now on.
    $this->serverFails = function (?Throwable $exception): void {
        $this->attempts = 0;
        mailTo(function () use ($exception): void {
            $this->attempts++;
            $exception === null || throw $exception;
        });
    };
    $this->refusal = new UnexpectedResponseException('450 later', 450);
    $this->silence = new TransportException('Connection to "x" timed out.');
});

describe('who is told', function (): void {
    it('sends one mail whatever was found, and once', function (): void {
        ($this->find)();
        ($this->find)(['trigger' => AlertTrigger::FailedJobs, 'subject' => '', 'data' => ['count' => 12, 'top' => []]]);
        AlertFinding::factory()->suspected()->create(['environment_id' => $this->environment->id]);

        ($this->tell)();
        ($this->tell)();

        Mail::assertSentCount(1);
        Mail::assertSent(BrandedMail::class, fn (BrandedMail $mail): bool => $mail->hasTo($this->user->email) && count($mail->entries) === 2);
        expect(AlertDelivery::sole())->sent_at->toEqual(now())->attempts->toBe(1)->uncertain->toBe(0)
            ->and(AlertFinding::query()->whereNotNull('settled_at')->pluck('message_id')->unique()->all())->toBe([AlertMessage::sole()->id]);
    });

    it('settles what nobody wants to hear, and does not tell it to somebody who asks later', function (Closure $change): void {
        $change($this);
        ($this->find)();
        ($this->tell)();
        expect(AlertFinding::sole())->settled_at->toEqual(now())->message_id->toBeNull()->and(AlertMessage::count())->toBe(0);

        mailOn();
        DB::table('alert_subscriptions')->delete();
        subscribe($this->user, $this->environment);
        ($this->tell)();
        Mail::assertNothingSent();
    })->with([
        'nobody subscribed' => [fn () => DB::table('alert_subscriptions')->delete()],
        'mail is off' => [fn () => config(['mail.default' => 'log'])],
        'a subscription without a membership' => [fn () => DB::table('team_user')->delete()],
    ]);

    it('sends nothing to somebody who may not have it any more, though it waits', function (Closure $change): void {
        $other = User::factory()->create();
        $this->team->users()->attach($other, ['role' => 'member']);
        subscribe($other, $this->environment);
        ($this->find)();
        ($this->compose)();
        expect(AlertDelivery::count())->toBe(2);

        $change($this);
        ($this->deliver)();

        Mail::assertSentCount(1);
        Mail::assertSent(BrandedMail::class, fn (BrandedMail $mail): bool => $mail->hasTo($other->email));
        expect(AlertDelivery::sole()->user_id)->toBe($other->id);
    })->with([
        'left the team' => [fn ($test) => app(RemoveMemberAction::class)($test->team, $test->user)],
        'switched off' => [fn ($test) => DB::table('alert_subscriptions')->where('user_id', $test->user->id)->delete()],
        'switched everything off' => [fn ($test) => app(DeleteSubscriptionsAction::class)($test->user)],
    ]);

    it('switches off the alerts of the team that somebody leaves, and no others', function (): void {
        $elsewhere = Environment::factory()->for(Team::factory()->withMember($this->user))->create();
        $colleague = $this->team->users()->whereKeyNot($this->user->id)->sole();
        subscribe($this->user, $elsewhere);
        subscribe($colleague, $this->environment);

        app(RemoveMemberAction::class)($this->team, $this->user);

        expect(DB::table('alert_subscriptions')->where('user_id', $this->user->id)->pluck('environment_id')->all())->toBe([$elsewhere->id])
            ->and(DB::table('alert_subscriptions')->where('user_id', $colleague->id)->exists())->toBeTrue();
    });

    it('tells the operator about the install, while there is one', function (): void {
        $find = fn () => AlertFinding::factory()->create(['environment_id' => null, 'trigger' => AlertTrigger::Install, 'data' => ['count' => 1], 'subject' => 'quarantine', 'hour' => now()]);
        $tell = function (): void {
            app(ComposeMessageAction::class)(null);
            ($this->deliver)();
        };
        $find();
        $tell();
        expect(AlertMessage::count())->toBe(0)->and(AlertFinding::sole()->settled_at)->not->toBeNull();

        config(['laradar.operator_email' => 'ops@example.com']);
        $this->travel(1)->hours();
        $find();
        $tell();
        Mail::assertSentCount(1);
        Mail::assertSent(BrandedMail::class, fn (BrandedMail $mail): bool => $mail->hasTo('ops@example.com'));
        expect(AlertDelivery::sole()->user_id)->toBeNull();

        $this->travel(1)->hours();
        $find();
        app(ComposeMessageAction::class)(null);
        config(['laradar.operator_email' => '']);
        ($this->deliver)();
        Mail::assertSentCount(1);
        expect(AlertDelivery::count())->toBe(1);
    });
});

it('sends six messages an hour, and then says how many it leaves out', function (?string $operator): void {
    config(['laradar.operator_email' => $operator ?? '']);
    $id = $operator === null ? $this->environment->id : null;
    $tell = function () use ($id): void {
        AlertFinding::factory()->create(['environment_id' => $id, ...($id === null ? ['trigger' => AlertTrigger::Install, 'data' => ['count' => 1]] : [])]);
        app(ComposeMessageAction::class)($id);
    };

    foreach (range(1, 20) as $minute) {
        $tell();
        $this->travel(1)->minutes();
    }

    expect(AlertMessage::count())->toBe(6)->and(AlertFinding::query()->whereNull('settled_at')->count())->toBe(14);

    $this->travel(40)->minutes();
    app(ComposeMessageAction::class)($id);
    ($this->deliver)();

    expect(AlertMessage::count())->toBe(7)->and(AlertFinding::query()->whereNull('settled_at')->count())->toBe(0);
    Mail::assertSent(BrandedMail::class, fn (BrandedMail $mail): bool => $id === null ? count($mail->entries) === 14 : $mail->more === 'And 4 more, which the list shows.');
})->with(['an environment' => [null], 'the install' => ['ops@example.com']]);

it('takes the first of every environment before the second of any', function (): void {
    $message = AlertMessage::factory()->create(['environment_id' => $this->environment->id]);
    AlertDelivery::factory()->count(500)->for($message, 'message')->create(['user_id' => fn () => User::factory()->create(['password' => 'x'])->id, 'next_attempt_at' => now()->subHour()]);
    $other = Environment::factory()->for($this->team)->create();
    subscribe($this->user, $other);
    AlertFinding::factory()->create(['environment_id' => $other->id]);
    ($this->compose)($other);

    $asked = 0;
    app(DeliverMessagesAction::class)(function () use (&$asked): bool {
        return ++$asked > 2;
    });

    Mail::assertSentCount(1);
    Mail::assertSent(BrandedMail::class, fn (BrandedMail $mail): bool => str_contains($mail->link, $other->uuid));
});

it('begins nothing more after forty seconds', function (): void {
    foreach (range(1, 3) as $number) {
        subscribe($user = User::factory()->create(), $this->environment);
        $this->team->users()->attach($user, ['role' => 'member']);
    }

    ($this->find)();
    ($this->compose)();
    $this->sent = 0;
    mailTo(function (): void {
        $this->sent++;
        $this->travel(20)->seconds();
    });
    ($this->deliver)();

    expect($this->sent)->toBe(2)->and(AlertDelivery::query()->where('attempts', 0)->count())->toBe(2);
});

describe('trying again', function (): void {
    beforeEach(function (): void {
        ($this->find)();
        ($this->compose)();
        $this->madeAt = CarbonImmutable::now();
        // Looks every minute, and gives the minutes in which it was tried.
        $this->minutesOfAttempts = function (int $minutes): array {
            $tried = [];

            foreach (range(0, $minutes) as $minute) {
                $this->travelTo($this->madeAt->addMinutes($minute));
                $before = $this->attempts;
                ($this->deliver)();
                $this->attempts === $before || $tried[] = $minute;
            }

            return $tried;
        };
    });

    it('pauses longer each time after a refusal, and gives up after six hours', function (): void {
        ($this->serverFails)($this->refusal);

        expect(($this->minutesOfAttempts)(600))->toBe([0, 1, 3, 7, 15, 31, 63, 123, 183, 243, 303, 363])
            ->and(AlertDelivery::sole())->failed_at->toEqual($this->madeAt->addMinutes(363))->sent_at->toBeNull()->uncertain->toBe(0);
    });

    it('makes at most three copies through a server that never answers in time', function (): void {
        $logged = [];
        Log::listen(function ($message) use (&$logged): void {
            $logged[] = $message->message.json_encode($message->context);
        });
        ($this->serverFails)($this->silence);

        expect(($this->minutesOfAttempts)(600))->toBe([0, 10, 130])
            ->and(AlertDelivery::sole())->failed_at->toEqual($this->madeAt->addMinutes(130))->uncertain->toBe(3)
            ->and(implode('', $logged))->toContain('not delivered')->not->toContain($this->user->email);
    });

    it('delivers once a server that hung for a quarter of an hour works again', function (): void {
        ($this->serverFails)($this->silence);
        expect(($this->minutesOfAttempts)(15))->toBe([0, 10]);

        mailOn();
        $this->travelTo($this->madeAt->addMinutes(130));
        ($this->deliver)();

        Mail::assertSentCount(1);
        expect(AlertDelivery::sole()->sent_at)->toEqual(now());
    });

    it('tries once more after a long break before it gives up', function (?string $failure): void {
        $this->travel(10)->hours();
        ($this->serverFails)($failure === null ? null : $this->{$failure});
        ($this->deliver)();
        ($this->deliver)();

        $delivery = AlertDelivery::sole();
        expect($this->attempts)->toBe(1)
            ->and($delivery->sent_at === null)->toBe($failure !== null)
            ->and($delivery->failed_at === null)->toBe($failure === null);
    })->with(['works' => [null], 'refuses' => ['refusal']]);

    it('leaves a delivery to the notifier that claims it first', function (): void {
        ($this->serverFails)(null);

        // Asked between reading what is due and claiming it, which is when another one takes it.
        app(DeliverMessagesAction::class)(function (): bool {
            AlertDelivery::query()->update(['attempts' => 1, 'next_attempt_at' => now()->addMinutes(5)]);

            return false;
        });

        expect($this->attempts)->toBe(0)->and(AlertDelivery::sole())->attempts->toBe(1)->sent_at->toBeNull();
    });

    it('keeps its claim for as long as a mail can take', function (): void {
        $this->attempts = 0;
        mailTo(function (): void {
            $this->attempts++;
            expect(AlertDelivery::sole()->next_attempt_at)->toEqual($this->madeAt->addMinutes(5));
            // A slow server, and another notifier that looks meanwhile.
            $this->travelTo($this->madeAt->addMinutes(4)->addSeconds(59));
            ($this->deliver)();
        });

        ($this->deliver)();

        expect($this->attempts)->toBe(1)->and(AlertDelivery::sole()->sent_at)->not->toBeNull();
    });

    it('counts a pause from the end of an attempt', function (Throwable $failure, int $minutes): void {
        mailTo(function () use ($failure): void {
            $this->travelTo($this->madeAt->addMinutes(2));

            throw $failure;
        });
        ($this->deliver)();

        expect(AlertDelivery::sole()->next_attempt_at)->toEqual($this->madeAt->addMinutes(2 + $minutes));
    })->with([
        'refused' => [fn () => $this->refusal, 1],
        'uncertain' => [fn () => $this->silence, 10],
    ]);
});

it('throws nothing and keeps nothing when the environment is deleted meanwhile', function (): void {
    atTheSameMoment(function (): array {
        $user = User::factory()->create();
        $environment = Environment::factory()->for(Team::factory()->withMember($user))->create();
        AlertSetting::factory()->create(['environment_id' => $environment->id]);
        subscribe($user, $environment);
        AlertFinding::factory()->create(['environment_id' => $environment->id]);

        return [$environment, [
            fn () => app(ComposeMessageAction::class)($environment->id),
            fn () => Environment::findOrFail($environment->id)->delete(),
        ]];
    }, function (array $results): void {
        expect($results)->toBe(['done', 'done'])->and(AlertMessage::count())->toBe(0)->and(AlertDelivery::count())->toBe(0);
    });
});
