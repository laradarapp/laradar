<?php

declare(strict_types=1);

use App\Actions\Auth\FindPendingLoginAction;
use App\Actions\Teams\FindCurrentTeamAction;
use App\Enums\TeamRole;
use App\Models\Team;
use App\Models\TeamInvitation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

const SECRET_OF_SAM = 'JBSWY3DPEHPK3PXP';
const LINK_IS_DEAD = 'You are logged in, but the invitation no longer works.';

beforeEach(function (): void {
    $this->freezeSecond();

    $this->maya = User::factory()->create(['name' => 'Maya']);
    $this->sam = User::factory()->create(['email' => 'sam@acme.example', 'password' => 'a-long-password']);
    Team::factory()->withMember($this->sam)->create();
    $this->team = Team::factory()->withMember($this->maya, TeamRole::Owner)->create(['name' => 'Acme']);
    $this->invitation = TeamInvitation::factory()->for($this->team)->create(['email' => 'sam@acme.example']);
    $this->link = "/invitations/{$this->invitation->token}";
    $this->useTwoFactor = fn () => $this->sam->forceFill([
        'two_factor_secret' => SECRET_OF_SAM, 'two_factor_recovery_codes' => [], 'two_factor_confirmed_at' => now(),
    ])->save();
    $this->hasJoined = fn (User $user): bool => $this->team->users()->whereKey($user->id)->exists();
});

it('shows a guest the login, and somebody logged in whether it is for them', function (): void {
    $expect = fn (string $component, bool $isYours) => $this->get($this->link)->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component("Invitations/{$component}")
            ->where('token', $this->invitation->token)
            ->where('invitation.email', 'sam@acme.example')
            ->where('is_yours', $isYours));

    $expect('LogIn', false);
    $this->actingAs($this->sam);
    $expect('Join', true);
    $this->flushSession();
    $this->actingAs($this->maya);
    $expect('Join', false);

    expect(($this->hasJoined)($this->sam))->toBeFalse();
});

it('logs in and joins', function (): void {
    $before = session()->getId();

    $this->post("{$this->link}/login", ['password' => 'a-long-password', 'email' => $this->maya->email])
        ->assertSessionHasNoErrors()
        ->assertRedirect('/')
        ->assertInertiaFlashMissing('notice')
        ->assertSessionHas(FindCurrentTeamAction::SESSION_KEY, $this->team->id);

    $this->assertAuthenticatedAs($this->sam);
    expect(session()->getId())->not->toBe($before)
        ->and(($this->hasJoined)($this->sam))->toBeTrue()
        ->and(TeamInvitation::count())->toBe(0);
});

it('counts a wrong password with those of the login page', function (): void {
    foreach (range(1, 3) as $ignored) {
        $this->post("{$this->link}/login", ['password' => 'wrong'])->assertSessionHasErrors('email');
    }

    foreach (range(1, 2) as $ignored) {
        $this->post('/login', ['email' => 'sam@acme.example', 'password' => 'wrong'])->assertSessionHasErrors('email');
    }

    $this->post("{$this->link}/login", ['password' => 'a-long-password'])
        ->assertSessionHasErrors(['email' => 'Too many attempts. Try again in 60 seconds.']);

    $this->assertGuest();
    expect(($this->hasJoined)($this->sam))->toBeFalse();
});

it('joins only after the code when two-factor login is on', function (): void {
    ($this->useTwoFactor)();

    $this->post("{$this->link}/login", ['password' => 'a-long-password'])->assertRedirect('/two-factor');
    $this->assertGuest();
    expect(($this->hasJoined)($this->sam))->toBeFalse()
        ->and(session(FindPendingLoginAction::SESSION_KEY)['invitation_id'])->toBe($this->invitation->id)
        ->and(json_encode(session(FindPendingLoginAction::SESSION_KEY)))->not->toContain($this->invitation->token);

    $this->post('/two-factor', ['code' => '000000'])->assertSessionHasErrors('code');
    expect(($this->hasJoined)($this->sam))->toBeFalse();

    $this->post('/two-factor', ['code' => twoFactorCode(SECRET_OF_SAM)])
        ->assertSessionHasNoErrors()
        ->assertRedirect('/')
        ->assertInertiaFlashMissing('notice')
        ->assertSessionHas(FindCurrentTeamAction::SESSION_KEY, $this->team->id);

    $this->assertAuthenticatedAs($this->sam);
    expect(($this->hasJoined)($this->sam))->toBeTrue()->and(TeamInvitation::count())->toBe(0);
});

it('signs in without joining when the invitation is revoked between password and code', function (): void {
    ($this->useTwoFactor)();
    $this->post("{$this->link}/login", ['password' => 'a-long-password']);
    $this->invitation->delete();

    $this->post('/two-factor', ['code' => twoFactorCode(SECRET_OF_SAM)])->assertRedirect('/')->assertInertiaFlash('notice', LINK_IS_DEAD);

    $this->assertAuthenticatedAs($this->sam);
    expect(($this->hasJoined)($this->sam))->toBeFalse();
});

it('signs in without joining when the invitation is revoked during the login', function (): void {
    // After the link was looked up.
    User::retrieved(fn () => TeamInvitation::query()->delete());

    $this->post("{$this->link}/login", ['password' => 'a-long-password'])->assertRedirect('/')->assertInertiaFlash('notice', LINK_IS_DEAD);

    $this->assertAuthenticatedAs($this->sam);
    expect(($this->hasJoined)($this->sam))->toBeFalse();
});

it('forgets the invitation when the user then logs in without it', function (): void {
    ($this->useTwoFactor)();
    $this->post("{$this->link}/login", ['password' => 'a-long-password']);
    $this->post('/login', ['email' => 'sam@acme.example', 'password' => 'a-long-password']);
    $this->post('/two-factor', ['code' => twoFactorCode(SECRET_OF_SAM)])->assertRedirect('/');

    expect(($this->hasJoined)($this->sam))->toBeFalse()->and(TeamInvitation::count())->toBe(1);
});

it('checks no password for a link that does not work', function (): void {
    $this->invitation->delete();

    $this->post("{$this->link}/login", ['password' => 'a-long-password'])->assertRedirect($this->link);

    $this->assertGuest();
});

it('lets somebody logged in join, under a new session id', function (): void {
    $browser = browser();
    $browser->post('/login', ['email' => 'sam@acme.example', 'password' => 'a-long-password']);
    // Somebody who has copied the cookies.
    $copy = clone $browser;
    $copy->get('/profile')->assertOk();

    $browser->post("{$this->link}/membership")->assertRedirect('/');

    expect(($this->hasJoined)($this->sam))->toBeTrue()->and(TeamInvitation::count())->toBe(0);
    $browser->get("/teams/{$this->team->id}/members")->assertOk();
    $copy->get('/profile')->assertRedirect('/login');

    $browser->post("{$this->link}/membership")->assertRedirect($this->link);
    $browser->get($this->link)
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->component('Invitations/Refused'));
});

it('remembers the team that was joined', function (): void {
    $this->actingAs($this->sam)->post("{$this->link}/membership")
        ->assertSessionHas(FindCurrentTeamAction::SESSION_KEY, $this->team->id);
});

it('does not let somebody else join, and keeps the invitation', function (): void {
    $eve = User::factory()->create();

    $this->actingAs($eve)->post("{$this->link}/membership")->assertForbidden();

    expect(($this->hasJoined)($eve))->toBeFalse()->and($this->invitation->fresh())->not->toBeNull();
});

it('leaves an owner who took over the invited address an owner', function (): void {
    $this->sam->update(['email' => 'old@acme.example']);
    $this->maya->update(['email' => 'sam@acme.example']);

    $this->actingAs($this->maya)->post("{$this->link}/membership")->assertRedirect('/');

    expect(DB::table('team_user')->where('team_id', $this->team->id)->pluck('role', 'user_id')->all())
        ->toBe([$this->maya->id => 'owner'])
        ->and(TeamInvitation::count())->toBe(0);
});
