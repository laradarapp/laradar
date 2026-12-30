<?php

declare(strict_types=1);

use App\Actions\Auth\CreateInvitedUserAction;
use App\Actions\Teams\FindCurrentTeamAction;
use App\DTOs\Auth\CreateInvitedUserDto;
use App\Enums\TeamRole;
use App\Models\Team;
use App\Models\TeamInvitation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

const NEW_ACCOUNT = ['name' => 'Sam', 'password' => 'a-long-password', 'password_confirmation' => 'a-long-password'];

beforeEach(function (): void {
    $this->freezeSecond();

    $this->maya = User::factory()->create(['name' => 'Maya']);
    $this->team = Team::factory()->withMember($this->maya, TeamRole::Owner)->create(['name' => 'Acme']);
    $this->invitation = TeamInvitation::factory()->for($this->team)
        ->create(['email' => 'sam@acme.example', 'invited_by' => $this->maya->id]);
    $this->link = "/invitations/{$this->invitation->token}";
    $this->stored = fn (): array => array_map(
        fn (string $table): string => DB::table($table)->orderByRaw('1, 2')->get()->toJson(),
        ['users', 'team_user', 'team_invitations'],
    );
});

it('shows who invited whom to what', function (): void {
    $this->get($this->link)->assertOk()->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('Invitations/CreateAccount')
        ->where('token', $this->invitation->token)
        ->where('invitation', ['team' => 'Acme', 'email' => 'sam@acme.example', 'role' => 'member', 'invited_by' => 'Maya'])
        ->where('is_yours', false));
});

it('changes nothing when a link is opened', function (): void {
    $before = ($this->stored)();

    $this->call('HEAD', $this->link)->assertOk();
    $this->get($this->link)->assertOk();
    $this->get($this->link)->assertOk();

    expect(($this->stored)())->toBe($before);
});

it('shows one page for every link that does not work, and creates nothing', function (Closure $spoil): void {
    $link = $spoil->call($this) ?? $this->link;
    $before = ($this->stored)();

    $page = $this->get($link)->assertOk()->assertDontSee('Acme')->assertDontSee('sam@')
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->component('Invitations/Refused')->missing('invitation'));
    $this->post("{$link}/account", NEW_ACCOUNT)->assertRedirect($link);

    // The page of a link that never was, but for its own address.
    $unknown = $this->get('/invitations/unknown')->getContent();
    expect(str_replace(basename($link), 'unknown', $page->getContent()))->toBe($unknown)
        ->and(($this->stored)())->toBe($before);
    $this->assertGuest();
})->with([
    'expired' => [function (): void {
        $this->travel(7)->days();
    }],
    'revoked' => [function (): void {
        $this->invitation->delete();
    }],
    'of a deleted team' => [function (): void {
        $this->team->delete();
    }],
    'cut off' => [fn (): string => substr($this->link, 0, -1)],
    'its hash' => [fn (): string => "/invitations/{$this->invitation->token_hash}"],
]);

it('creates the account, joins the team once, and signs in', function (): void {
    $before = session()->getId();
    $response = $this->post("{$this->link}/account", [
        ...NEW_ACCOUNT, 'email' => 'eve@acme.example', 'role' => 'owner', 'team_id' => Team::factory()->create()->id,
    ]);

    $response->assertRedirect('/')->assertSessionHasNoErrors()->assertSessionHas(FindCurrentTeamAction::SESSION_KEY, $this->team->id);
    $sam = User::query()->firstWhere('email', 'sam@acme.example');
    $this->assertAuthenticatedAs($sam);

    expect(session()->getId())->not->toBe($before)
        ->and($sam->name)->toBe('Sam')
        ->and($sam->teams()->sole()->only('id', 'name'))->toBe(['id' => $this->team->id, 'name' => 'Acme'])
        ->and((array) DB::table('team_user')->where('user_id', $sam->id)->first(['role', 'joined_at']))
        ->toBe(['role' => 'member', 'joined_at' => now()->format('Y-m-d H:i:s')])
        ->and(TeamInvitation::count())->toBe(0)
        ->and(User::query()->where('email', 'eve@acme.example')->exists())->toBeFalse();

    $this->post('/logout');
    $this->post("{$this->link}/account", NEW_ACCOUNT)->assertRedirect($this->link);
    $this->get($this->link)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->component('Invitations/Refused'));
});

it('gives the role of the invitation', function (): void {
    $this->invitation->update(['role' => TeamRole::Owner]);

    $this->post("{$this->link}/account", NEW_ACCOUNT)->assertRedirect('/');

    expect(DB::table('team_user')->latest('user_id')->value('role'))->toBe('owner');
});

it('refuses a bad name or password, and leaves the link usable', function (array $input, string $field): void {
    $before = ($this->stored)();

    $this->post("{$this->link}/account", [...NEW_ACCOUNT, ...$input])->assertSessionHasErrors($field);
    expect(($this->stored)())->toBe($before);
    $this->assertGuest();

    $this->post("{$this->link}/account", NEW_ACCOUNT)->assertRedirect('/');
})->with([
    [['name' => ''], 'name'],
    [['password' => 'eleven-char', 'password_confirmation' => 'eleven-char'], 'password'],
    [['password_confirmation' => 'something-different'], 'password'],
]);

it('leads back to the link when the address has an account by now', function (): void {
    // Another request creates it after this one has looked the invitation up.
    $isDone = false;
    User::creating(function () use (&$isDone): void {
        if (! $isDone) {
            $isDone = true;
            User::factory()->create(['email' => 'sam@acme.example', 'name' => 'First']);
        }
    });

    $this->post("{$this->link}/account", NEW_ACCOUNT)->assertRedirect($this->link);

    $this->assertGuest();
    expect(TeamInvitation::count())->toBe(1)->and($this->team->users()->count())->toBe(1);
});

it('creates no account when the invitation stops working in the meantime', function (Closure $spoil): void {
    $spoil->call($this);

    expect(app(CreateInvitedUserAction::class)($this->invitation->id, new CreateInvitedUserDto('Sam', 'a-long-password')))->toBeNull()
        ->and(User::count())->toBe(1);
})->with([
    'revoked' => [function (): void {
        $this->invitation->delete();
    }],
    'expired' => [function (): void {
        $this->travel(7)->days();
    }],
]);

it('is for guests', function (): void {
    $before = ($this->stored)();

    $this->actingAs($this->maya)->post("{$this->link}/account", NEW_ACCOUNT)->assertRedirect('/');

    expect(($this->stored)())->toBe($before);
});

it('creates one account when the form is sent twice at once', function (): void {
    atTheSameMoment(
        function (): array {
            $team = Team::factory()->withMember(User::factory()->create(), TeamRole::Owner)->create();
            $id = TeamInvitation::factory()->for($team)->create(['email' => 'lee@acme.example', 'invited_by' => null])->id;
            $attempt = function () use ($id): void {
                app(CreateInvitedUserAction::class)($id, new CreateInvitedUserDto('Lee', 'a-long-password'))
                    ?? throw new RuntimeException('refused');
            };

            return [$team, [$attempt, $attempt]];
        },
        function (array $outcomes): void {
            expect($outcomes)->toEqualCanonicalizing(['done', RuntimeException::class])
                ->and(User::query()->where('email', 'lee@acme.example')->count())->toBe(1)
                ->and(DB::table('team_user')->count())->toBe(2);
        },
    );
});

it('keeps the token out of the session in plain text', function (bool $isEncrypted): void {
    // Without encryption it can be found, which shows that the test can fail.
    config(['session.encrypt' => $isEncrypted]);
    $browser = browser();
    $found = fn (): bool => str_contains(implode("\n", sessionPayloads()), $this->invitation->token);

    $browser->get($this->link)->assertOk();
    expect($found())->toBe(! $isEncrypted);

    $browser->post("{$this->link}/account", ['name' => 'Sam', 'password' => 'short', 'password_confirmation' => 'short'])
        ->assertSessionHasErrors('password');
    expect($found())->toBe(! $isEncrypted);
})->with(['encrypted' => [true], 'not encrypted' => [false]]);
