<?php

declare(strict_types=1);

use App\Actions\Teams\FindCurrentTeamAction;
use App\Models\Team;
use App\Models\User;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;

beforeEach(function (): void {
    $this->user = User::factory()->create();
    $this->session = new Store('test', new ArraySessionHandler(1));
    $this->find = fn (): ?Team => app(FindCurrentTeamAction::class)($this->user, $this->session);
    $this->remember = fn (Team $team) => $this->session->put(FindCurrentTeamAction::SESSION_KEY, $team->id);
});

it('gives the oldest team until one is remembered', function (): void {
    Team::factory()->create();
    [$oldest, $newer] = Team::factory(2)->withMember($this->user)->create();

    expect(($this->find)()?->id)->toBe($oldest->id);

    ($this->remember)($newer);

    expect(($this->find)()?->id)->toBe($newer->id);
});

it('forgets a team that the user has left', function (): void {
    [$oldest, $newer] = Team::factory(2)->withMember($this->user)->create();
    ($this->remember)($newer);

    $newer->users()->detach($this->user);

    expect(($this->find)()?->id)->toBe($oldest->id);
});

it('gives nothing to a user without a team', function (): void {
    ($this->remember)(Team::factory()->create());

    expect(($this->find)())->toBeNull();
});
