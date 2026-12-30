<?php

declare(strict_types=1);

use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    $this->user = User::factory()->create(['name' => 'Maya', 'email' => 'maya@acme.example', 'password' => 'a-long-password']);
    $this->save = fn (array $changes) => $this->actingAs($this->user)
        ->put('/profile', ['name' => 'Maya', 'email' => 'maya@acme.example', ...$changes]);
});

it('shows the details of the user', function (): void {
    $team = Team::factory()->withMember($this->user)->create();

    $this->actingAs($this->user)->get('/profile')->assertOk()->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('Profile/Show')
        ->where('team.id', $team->id)
        ->where('profile', ['name' => 'Maya', 'email' => 'maya@acme.example']));
});

it('opens for a user without a team', function (): void {
    $this->actingAs($this->user)->get('/profile')->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('team', null));
});

it('changes the name without a password', function (): void {
    ($this->save)(['name' => 'Maya Okonkwo'])->assertRedirect('/profile')->assertInertiaFlash('notice', 'Your details are saved.');

    expect($this->user->fresh()->name)->toBe('Maya Okonkwo');
});

it('changes the address only with the right password, and mails nobody', function (): void {
    Mail::fake();
    Notification::fake();

    ($this->save)(['email' => 'new@acme.example'])->assertSessionHasErrors('password');
    ($this->save)(['email' => 'new@acme.example', 'password' => 'wrong'])
        ->assertSessionHasErrors(['password' => 'That is not your password.']);
    expect($this->user->fresh()->email)->toBe('maya@acme.example');

    ($this->save)(['email' => 'New@Acme.example', 'password' => 'a-long-password'])->assertSessionHasNoErrors();
    expect($this->user->fresh()->email)->toBe('new@acme.example');

    Mail::assertNothingOutgoing();
    Notification::assertNothingSent();
});

it('takes the present address in capitals for no change', function (): void {
    ($this->save)(['email' => 'MAYA@acme.example'])->assertSessionHasNoErrors();

    expect($this->user->fresh()->email)->toBe('maya@acme.example');
});

it('refuses the address of another account, whatever its case', function (): void {
    User::factory()->create(['email' => 'rafael@acme.example']);

    ($this->save)(['email' => 'RAFAEL@acme.example', 'password' => 'a-long-password'])->assertSessionHasErrors('email');

    expect($this->user->fresh()->email)->toBe('maya@acme.example');
});

it('refuses the sixth password in a minute, even the right one', function (): void {
    $this->freezeTime();

    foreach (range(1, 5) as $ignored) {
        ($this->save)(['email' => 'new@acme.example', 'password' => 'wrong']);
    }

    ($this->save)(['email' => 'new@acme.example', 'password' => 'a-long-password'])->assertSessionHasErrors('password');

    expect($this->user->fresh()->email)->toBe('maya@acme.example');
});

it('changes nobody else, and nothing else', function (): void {
    $other = User::factory()->create(['name' => 'Rafael']);
    $team = Team::factory()->withMember($this->user)->create();
    $before = $this->user->fresh()->getAttributes();

    ($this->save)([
        'name' => 'Changed', 'id' => $other->id, 'user_id' => $other->id, 'role' => 'owner', 'two_factor_confirmed_at' => now(),
    ])->assertSessionHasNoErrors();

    $after = $this->user->fresh()->getAttributes();

    expect($other->fresh()->name)->toBe('Rafael')
        ->and(array_keys(array_diff_assoc($after, $before)))->toBeIn([['name'], ['name', 'updated_at']])
        ->and($team->users()->sole()->pivot->role)->toBe('member');
});

it('makes the reset links of both addresses useless when the address changes', function (): void {
    $token = Password::createToken($this->user);
    // Left by somebody else who had the new address.
    DB::table('password_reset_tokens')->insert(['email' => 'new@acme.example', 'token' => bcrypt('theirs'), 'created_at' => now()]);

    ($this->save)(['name' => 'Changed'])->assertSessionHasNoErrors();
    expect(Password::tokenExists($this->user->fresh(), $token))->toBeTrue();

    ($this->save)(['email' => 'new@acme.example', 'password' => 'a-long-password'])->assertSessionHasNoErrors();
    $user = $this->user->fresh();

    expect(Password::tokenExists($user, $token))->toBeFalse()
        ->and(Password::tokenExists($user, 'theirs'))->toBeFalse()
        ->and(DB::table('password_reset_tokens')->count())->toBe(0);
});
