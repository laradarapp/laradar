<?php

declare(strict_types=1);

use App\Actions\Teams\ChangeRoleAction;
use App\Enums\TeamRole;
use App\Models\Environment;
use App\Models\Team;
use App\Models\TeamInvitation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    $this->owner = User::factory()->create(['name' => 'Maya', 'email' => 'maya@acme.example', 'password' => 'a-long-password']);
    $this->member = User::factory()->create(['name' => 'Rafael', 'email' => 'rafael@acme.example', 'password' => 'a-long-password']);
    $this->team = Team::factory()->withMember($this->owner, TeamRole::Owner)->withMember($this->member)->create(['name' => 'Acme']);
    $this->url = "/teams/{$this->team->id}";
    $this->roles = fn (): array => DB::table('team_user')->where('team_id', $this->team->id)->pluck('role', 'user_id')->all();
    $this->before = [$this->owner->id => 'owner', $this->member->id => 'member'];
    $this->logIn = function (string $email): object {
        $browser = browser();
        $browser->post('/login', ['email' => $email, 'password' => 'a-long-password'])->assertRedirect('/');

        return $browser;
    };
});

it('lets an owner change a role', function (): void {
    $this->actingAs($this->owner)->put("{$this->url}/members/{$this->member->id}", ['role' => 'owner'])
        ->assertRedirect("{$this->url}/members")
        ->assertInertiaFlash('notice', 'Rafael is now an owner.');
    expect(($this->roles)())->toBe([$this->owner->id => 'owner', $this->member->id => 'owner']);

    $this->put("{$this->url}/members/{$this->owner->id}", ['role' => 'member'])
        ->assertInertiaFlash('notice', 'Maya is now a member.');
    expect(($this->roles)())->toEqual([$this->owner->id => 'member', $this->member->id => 'owner']);
});

it('does not claim to have changed the role of somebody who has just left', function (): void {
    // After the route has found the membership.
    app()->resolving(ChangeRoleAction::class, fn () => $this->team->users()->detach($this->member));

    $this->actingAs($this->owner)->put("{$this->url}/members/{$this->member->id}", ['role' => 'owner'])
        ->assertNotFound()
        ->assertInertiaFlashMissing('notice');
});

it('refuses a role that does not exist', function (mixed $role): void {
    $this->actingAs($this->owner)->put("{$this->url}/members/{$this->member->id}", ['role' => $role])
        ->assertSessionHasErrors('role');

    expect(($this->roles)())->toBe($this->before);
})->with(['admin', '', [['owner']]]);

it('lets an owner remove a member, whose account stays', function (): void {
    $this->actingAs($this->owner)->delete("{$this->url}/members/{$this->member->id}")
        ->assertRedirect("{$this->url}/members")
        ->assertInertiaFlash('notice', 'Rafael is removed from Acme. They could see the ingest tokens of its environments: rotate those '
            .'if nobody outside the team may know them.');

    expect(($this->roles)())->toBe([$this->owner->id => 'owner'])->and($this->member->fresh())->not->toBeNull();
});

it('leads owners who removed themselves home', function (): void {
    $this->team->users()->updateExistingPivot($this->member, ['role' => 'owner']);

    $this->actingAs($this->owner)->followingRedirects()->delete("{$this->url}/members/{$this->owner->id}")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->component('Teams/Create'));

    expect(($this->roles)())->toBe([$this->member->id => 'owner']);
});

it('lets a member leave', function (): void {
    $this->actingAs($this->member)->delete("{$this->url}/membership")
        ->assertRedirect('/')
        ->assertInertiaFlash('notice', 'You have left Acme.');

    expect(($this->roles)())->toBe([$this->owner->id => 'owner']);
});

it('tells the only owner to make somebody else an owner first', function (string $method, string $path, array $data): void {
    $path = str_replace('{user}', (string) $this->owner->id, $path);

    $this->actingAs($this->owner)->call($method, $this->url.$path, $data)
        ->assertSessionHasErrors(['member' => 'A team needs at least one owner. Make somebody else an owner first.']);

    expect(($this->roles)())->toBe($this->before);

    $this->team->users()->updateExistingPivot($this->member, ['role' => 'owner']);
    $this->call($method, $this->url.$path, $data)->assertSessionHasNoErrors();

    expect($this->owner->can('manageMembers', $this->team))->toBeFalse();
})->with([
    'demoted' => ['PUT', '/members/{user}', ['role' => 'member']],
    'removed' => ['DELETE', '/members/{user}', []],
    'leaving' => ['DELETE', '/membership', []],
]);

it('ends the invitations that somebody made who is no longer an owner', function (Closure $end): void {
    $this->team->users()->updateExistingPivot($this->member, ['role' => 'owner']);
    $invite = fn (Team $team, User $inviter): int => TeamInvitation::factory()->for($team)->create(['invited_by' => $inviter->id])->id;
    $invite($this->team, $this->member);
    $invite($this->team, $this->member);
    $kept = [
        $invite($this->team, $this->owner),
        $invite(Team::factory()->withMember($this->member, TeamRole::Owner)->create(), $this->member),
    ];

    $end->call($this)->assertRedirect()->assertSessionHasNoErrors();

    expect(TeamInvitation::query()->orderBy('id')->pluck('id')->all())->toBe($kept);
})->with([
    'removed' => [fn () => $this->actingAs($this->owner)->delete("{$this->url}/members/{$this->member->id}")],
    'demoted' => [fn () => $this->actingAs($this->owner)->put("{$this->url}/members/{$this->member->id}", ['role' => 'member'])],
    'leaving' => [fn () => $this->actingAs($this->member)->delete("{$this->url}/membership")],
]);

it('keeps the invitations of an owner who stays one', function (string $method, string $path, array $data): void {
    TeamInvitation::factory()->for($this->team)->create(['invited_by' => $this->owner->id]);

    // The only owner cannot go, and making an owner an owner changes nothing.
    $this->actingAs($this->owner)->call($method, $this->url.str_replace('{user}', (string) $this->owner->id, $path), $data)->assertRedirect();

    expect($this->team->invitations()->count())->toBe(1);
})->with([
    'not demoted' => ['PUT', '/members/{user}', ['role' => 'member']],
    'not removed' => ['DELETE', '/members/{user}', []],
    'an owner as before' => ['PUT', '/members/{user}', ['role' => 'owner']],
]);

it('refuses a member who changes or removes anybody', function (string $method): void {
    foreach ([$this->owner, $this->member] as $user) {
        $this->actingAs($this->member)->call($method, "{$this->url}/members/{$user->id}", ['role' => 'owner'])->assertForbidden();
    }

    expect(($this->roles)())->toBe($this->before);
})->with(['PUT', 'DELETE']);

it('does not find a user of another team', function (string $method): void {
    $stranger = User::factory()->create();
    $other = Team::factory()->withMember($stranger)->withMember($this->owner, TeamRole::Owner)->create();

    $this->actingAs($this->owner)->call($method, "{$this->url}/members/{$stranger->id}", ['role' => 'owner'])->assertNotFound();

    expect($other->users()->whereKey($stranger->id)->sole()->pivot->role)->toBe('member');
})->with(['PUT', 'DELETE']);

it('shuts out a removed member on the next request of their open session', function (): void {
    $environment = Environment::factory()->for($this->team)->create();
    $browser = ($this->logIn)('rafael@acme.example');
    $browser->get("{$this->url}/members")->assertOk();
    $browser->get("/environments/{$environment->uuid}/requests")->assertOk();

    $this->team->users()->detach($this->member);

    $browser->get("{$this->url}/members")->assertForbidden();
    $browser->get("/environments/{$environment->uuid}/requests")->assertForbidden();
    $browser->get("/environments/{$environment->uuid}/requests", [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => Inertia::getVersion(),
        'X-Inertia-Partial-Component' => 'Events/Requests',
        'X-Inertia-Partial-Data' => 'summary,chart,table',
    ])->assertForbidden();
});

it('refuses a demoted owner on the next request of their open session', function (): void {
    $this->team->users()->updateExistingPivot($this->member, ['role' => 'owner']);
    $browser = ($this->logIn)('rafael@acme.example');
    $browser->send('PUT', "{$this->url}/members/{$this->owner->id}", ['role' => 'owner'])->assertRedirect("{$this->url}/members");

    $this->team->users()->updateExistingPivot($this->member, ['role' => 'member']);

    $browser->send('PUT', "{$this->url}/members/{$this->owner->id}", ['role' => 'member'])->assertForbidden();
    expect(($this->roles)())->toBe($this->before);
});

it('tells the page who may manage members', function (): void {
    foreach ([[$this->owner, true], [$this->member, false]] as [$user, $mayManage]) {
        // The session of another user would end here, because it holds the hash of their password.
        $this->flushSession()->actingAs($user)->get("{$this->url}/members")
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('can_manage', $mayManage));
    }
});
