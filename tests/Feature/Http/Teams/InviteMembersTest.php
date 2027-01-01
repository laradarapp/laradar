<?php

declare(strict_types=1);

use App\Enums\TeamRole;
use App\Mail\BrandedMail;
use App\Models\Team;
use App\Models\TeamInvitation;
use App\Models\User;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    $this->freezeSecond();
    config(['app.url' => 'https://laradar.example']);
    mailOn();

    $this->owner = User::factory()->create(['name' => 'Maya']);
    $this->member = User::factory()->create(['email' => 'rafael@acme.example']);
    $this->team = Team::factory()->withMember($this->owner, TeamRole::Owner)->withMember($this->member)->create(['name' => 'Acme']);
    $this->url = "/teams/{$this->team->id}";
    $this->invite = fn (string $email, string $role = 'member'): TestResponse => $this->actingAs($this->owner)
        ->post("{$this->url}/invitations", ['email' => $email, 'role' => $role]);
    $this->props = function (User $user): array {
        $props = [];
        $this->flushSession();
        $this->actingAs($user)->get("{$this->url}/members")->assertInertia(function (AssertableInertia $page) use (&$props): void {
            $props = $page->toArray()['props'];
        });

        return $props;
    };
});

it('mails a link that the page shows as well, and stores neither in plain text', function (): void {
    ($this->invite)('Sam@Acme.Example', 'owner')
        ->assertRedirect("{$this->url}/members")
        ->assertInertiaFlash('notice', 'The invitation is sent to sam@acme.example.');

    $link = Mail::sent(BrandedMail::class)->sole()->link;
    $token = Str::after($link, 'https://laradar.example/invitations/');
    expect($token)->toMatch('/^[A-Za-z0-9]{48}$/');

    Mail::assertSent(BrandedMail::class, fn (BrandedMail $mail): bool => $mail->hasTo('sam@acme.example')
        && str_contains($mail->render(), 'Maya invited you as an owner.'));

    $row = (array) DB::table('team_invitations')->sole();
    expect($row)->toMatchArray([
        'team_id' => $this->team->id,
        'email' => 'sam@acme.example',
        'role' => 'owner',
        'token_hash' => hash('sha256', $token),
        'invited_by' => $this->owner->id,
        'expires_at' => now()->addDays(7)->format('Y-m-d H:i:s'),
    ])->and(json_encode($row))->not->toContain($token);

    expect(($this->props)($this->owner)['invitations'])->toBe([[
        'id' => $row['id'],
        'email' => 'sam@acme.example',
        'role' => 'owner',
        'invited_by' => 'Maya',
        'expires_at' => now()->addDays(7)->toJSON(),
        'link' => $link,
    ]]);
});

it('shows a member nothing of the invitations', function (): void {
    $invitation = TeamInvitation::factory()->for($this->team)->create();

    $props = ($this->props)($this->member);

    expect($props)->not->toHaveKey('invitations')
        ->and(json_encode($props))->not->toContain($invitation->email)->not->toContain($invitation->token);
});

it('lets no member invite or revoke', function (): void {
    $invitation = TeamInvitation::factory()->for($this->team)->create();

    $this->actingAs($this->member);
    $this->post("{$this->url}/invitations", ['email' => 'sam@acme.example', 'role' => 'member'])->assertForbidden();
    $this->delete("{$this->url}/invitations/{$invitation->id}")->assertForbidden();

    expect(TeamInvitation::sole()->id)->toBe($invitation->id);
    Mail::assertNothingSent();
});

it('replaces an earlier invitation of the address, also an expired one', function (int $days): void {
    ($this->invite)('sam@acme.example');
    $first = TeamInvitation::sole();
    $other = TeamInvitation::factory()->create(['email' => 'sam@acme.example']);

    $this->travel($days)->days();
    ($this->invite)('SAM@acme.example', 'owner')->assertSessionHasNoErrors();

    $second = $this->team->invitations()->sole();
    expect($second->role)->toBe(TeamRole::Owner)
        ->and($second->token_hash)->not->toBe($first->token_hash)
        ->and($second->expires_at->equalTo(now()->addDays(7)))->toBeTrue()
        // That of another team stays.
        ->and($other->fresh())->not->toBeNull();
})->with([0, 8]);

it('does not invite a member', function (): void {
    ($this->invite)('Rafael@Acme.Example')->assertSessionHasErrors(['email' => 'rafael@acme.example is already in this team.']);

    expect(TeamInvitation::count())->toBe(0);
    Mail::assertNothingSent();
});

it('refuses what is not an address or a role', function (array $input, string $field): void {
    $this->actingAs($this->owner)->post("{$this->url}/invitations", [
        'email' => 'sam@acme.example', 'role' => 'member', ...$input,
    ])->assertSessionHasErrors($field);

    expect(TeamInvitation::count())->toBe(0);
})->with([
    [['email' => ''], 'email'],
    [['email' => 'sam'], 'email'],
    [['email' => str_repeat('a', 250).'@acme.example'], 'email'],
    [['role' => 'admin'], 'role'],
]);

it('keeps an invitation that could not be mailed, and says what to do', function (array $config, string $notice): void {
    Mail::swap(Mail::getFacadeRoot()->manager);
    config($config);

    ($this->invite)('sam@acme.example')->assertInertiaFlash('notice', $notice);

    expect(($this->props)($this->owner)['invitations'][0]['link'])->toStartWith('https://laradar.example/invitations/');
})->with([
    'mail is off' => [['mail.default' => 'array'], 'Mail is off. Copy the link and send it yourself.'],
    'the server does not answer' => [
        ['mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1],
        'The mail could not be sent. Copy the link and send it yourself.',
    ],
]);

it('revokes an invitation', function (): void {
    $invitation = TeamInvitation::factory()->for($this->team)->create(['email' => 'sam@acme.example']);

    $this->actingAs($this->owner)->delete("{$this->url}/invitations/{$invitation->id}")
        ->assertRedirect("{$this->url}/members")
        ->assertInertiaFlash('notice', 'The invitation of sam@acme.example no longer works.');

    expect(TeamInvitation::count())->toBe(0);
});

it('does not claim to have revoked an invitation that was just used', function (): void {
    $invitation = TeamInvitation::factory()->for($this->team)->create();
    // After the route has found it.
    TeamInvitation::retrieved(fn (TeamInvitation $found) => DB::table('team_invitations')->delete($found->id));

    $this->actingAs($this->owner)->delete("{$this->url}/invitations/{$invitation->id}")
        ->assertNotFound()
        ->assertInertiaFlashMissing('notice');
});

it('answers 404 for an invitation of another team, and keeps it', function (): void {
    $invitation = TeamInvitation::factory()->create();

    $this->actingAs($this->owner)->delete("{$this->url}/invitations/{$invitation->id}")->assertNotFound();

    expect($invitation->fresh())->not->toBeNull();
});

it('lists only invitations of the team that still work', function (): void {
    TeamInvitation::factory()->create();
    TeamInvitation::factory()->for($this->team)->create(['expires_at' => now()]);
    $working = TeamInvitation::factory()->for($this->team)->create(['expires_at' => now()->addSecond()]);

    expect(array_column(($this->props)($this->owner)['invitations'], 'id'))->toBe([$working->id]);
});

it('lists an invitation without a link when APP_KEY is lost, and without a name when the inviter is gone', function (): void {
    $invitation = TeamInvitation::factory()->for($this->team)->create();
    $invitation->inviter->delete();
    DB::table('team_invitations')->update([
        'token' => (new Encrypter(random_bytes(32), 'AES-256-CBC'))->encryptString('a-token'),
    ]);

    expect(($this->props)($this->owner)['invitations'][0])->toMatchArray(['link' => null, 'invited_by' => null]);
});

it('takes 20 invitations of one person in an hour', function (): void {
    foreach (range(1, 20) as $number) {
        ($this->invite)("person-{$number}@acme.example")->assertSessionHasNoErrors();
    }

    ($this->invite)('one-more@acme.example')
        ->assertSessionHasErrors(['email' => 'You have made too many invitations. Try again in 60 minutes.']);
    Mail::assertSentCount(20);
    expect($this->team->invitations()->count())->toBe(20);

    $other = User::factory()->create();
    $this->team->users()->attach($other, ['role' => 'owner', 'joined_at' => now()]);
    $this->flushSession()->actingAs($other)->post("{$this->url}/invitations", ['email' => 'one-more@acme.example', 'role' => 'member'])
        ->assertSessionHasNoErrors();

    $this->travel(61)->minutes();
    $this->flushSession();
    ($this->invite)('later@acme.example')->assertSessionHasNoErrors();
});
