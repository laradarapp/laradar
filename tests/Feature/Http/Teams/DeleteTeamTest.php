<?php

declare(strict_types=1);

use App\Actions\Environments\CreateEnvironmentAction;
use App\Actions\Teams\DeleteTeamAction;
use App\DTOs\Environments\CreateEnvironmentDto;
use App\Enums\TeamRole;
use App\Models\Environment;
use App\Models\Team;
use App\Models\TeamInvitation;
use App\Models\User;
use App\Services\ClickHouse\ClickHouse;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Log;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    $this->owner = User::factory()->create(['password' => 'a-long-password']);
    $this->member = User::factory()->create(['password' => 'a-long-password']);
    $this->team = Team::factory()->withMember($this->owner, TeamRole::Owner)->withMember($this->member)->create(['name' => 'Acme']);
    $this->environments = Environment::factory(2)->for($this->team)->create();
    $this->url = "/teams/{$this->team->id}";
    $this->useClickHousePort = function (int $port): void {
        config(['laradar.clickhouse.port' => $port]);
        app()->forgetInstance(ClickHouse::class);
    };
    // One line for each deletion that could not reach ClickHouse, and so proof that it was asked.
    $this->logged = [];
    Log::listen(function ($message): void {
        $this->logged[] = $message->message;
    });
    $this->nothingIsDeleted = function (): void {
        expect($this->team->fresh())->not->toBeNull()
            ->and($this->team->environments()->count())->toBe(2)
            ->and($this->team->users()->count())->toBe(2)
            ->and($this->logged)->toBe([]);
    };
});

it('shows an owner what goes, with the invitations that still work', function (): void {
    TeamInvitation::factory()->for($this->team)->create(['expires_at' => now()->addDay()]);
    TeamInvitation::factory()->for($this->team)->create(['expires_at' => now()->subDay()]);
    Environment::factory()->create();

    $this->actingAs($this->owner)->get("{$this->url}/delete")->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('Teams/Delete')
            ->has('environments', 2)
            ->where('members', 2)
            ->where('invitations', 1));
});

it('refuses a member, and an owner without the right password', function (): void {
    ($this->useClickHousePort)(1);

    $this->actingAs($this->member)->get("{$this->url}/delete")->assertForbidden();
    $this->delete($this->url, ['password' => 'a-long-password'])->assertForbidden();

    $this->flushSession()->actingAs($this->owner)->delete($this->url)->assertSessionHasErrors('password');
    $this->delete($this->url, ['password' => 'wrong'])
        ->assertSessionHasErrors(['password' => 'That is not your password.']);

    ($this->nothingIsDeleted)();
});

it('deletes the team with its environments, whatever ClickHouse does', function (?Closure $port): void {
    $uuids = $this->environments->pluck('uuid')->all();
    $this->environments->each(fn (Environment $environment) => storeRecords($environment, [requestRecord()]));
    TeamInvitation::factory()->for($this->team)->create();
    $other = Team::factory()->withMember($this->member)->create();
    $kept = Environment::factory()->for($other)->create();
    $this->environments->push($kept)->each(fn (Environment $environment) => storeAlerts($environment, $this->member));
    $this->environments->pop();
    $figures = fn (): int => $this->storedFigures($uuids)['rows'];
    $users = User::count();
    expect($figures())->toBe(2);
    // The drainer above says so when it is the first to set how long this database keeps events.
    $this->logged = [];

    $real = config('laradar.clickhouse.port');
    if ($port !== null) {
        ($this->useClickHousePort)($port());
    }

    $startedAt = microtime(true);
    $this->actingAs($this->owner)->delete($this->url, ['password' => 'a-long-password'])
        ->assertRedirect('/')
        ->assertInertiaFlash('notice', 'Acme is deleted. Removing its events from storage can take up to 90 days.');

    expect(microtime(true) - $startedAt)->toBeLessThan(10);

    ($this->useClickHousePort)($real);

    expect(Team::pluck('id')->all())->toBe([$other->id])
        ->and(Environment::pluck('id')->all())->toBe([$kept->id])
        ->and(TeamInvitation::count())->toBe(0)
        ->and(array_unique(alertRows()))->toBe(['alert_settings' => 1])
        ->and(User::count())->toBe($users);

    // It was the only team of one, and one of two of the other.
    $this->get('/')->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->component('Teams/Create'));
    $this->flushSession()->actingAs($this->member)->get('/')->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('Environments/Index')
        ->has('environments', 1)
        ->where('environments.0.uuid', $kept->uuid));

    foreach ($this->environments as $environment) {
        $this->withToken($environment->token)->get('/api/v1/ingest')->assertUnauthorized();
    }

    $this->withToken($kept->token)->get('/api/v1/ingest')->assertNoContent();

    if ($port === null) {
        $giveUpAt = microtime(true) + 60;

        while ($figures() !== 0 && microtime(true) < $giveUpAt) {
            usleep(200_000);
        }

        expect($figures())->toBe(0)->and($this->logged)->toBe([]);
    } else {
        // One try for both environments.
        expect($figures())->toBe(2)->and($this->logged)->toHaveCount(1);
    }
})->with([
    'running' => [null],
    'refusing' => [fn (): int => 1],
    'silent' => [fn (): int => silentPort()],
]);

it('keeps the environments when the team cannot be deleted', function (): void {
    ($this->useClickHousePort)(1);
    Exceptions::fake();
    Team::deleting(fn () => throw new RuntimeException('The connection is lost.'));

    $this->actingAs($this->owner)->delete($this->url, ['password' => 'a-long-password'])->assertInternalServerError();

    ($this->nothingIsDeleted)();
});

it('leaves no environment behind that is created at the same moment', function (): void {
    ($this->useClickHousePort)(1);

    atTheSameMoment(
        prepare: function (): array {
            $id = Team::factory()->create()->id;
            $create = fn () => app(CreateEnvironmentAction::class)(Team::findOrFail($id), new CreateEnvironmentDto('Shop', 'Testing'));
            // Waits behind the other. Whatever was read before waiting would then lack the new environment.
            $delete = function () use ($id): void {
                usleep(300_000);
                app(DeleteTeamAction::class)(Team::findOrFail($id));
            };

            return [Team::findOrFail($id), [$create, $delete]];
        },
        assert: function (array $results): void {
            expect($results)->toBe(['done', 'done'])
                ->and(Environment::count())->toBe(0)
                ->and(Team::count())->toBe(0);
        },
    );
});
