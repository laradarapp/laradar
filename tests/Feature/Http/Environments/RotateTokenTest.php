<?php

declare(strict_types=1);

use App\Models\Environment;
use App\Models\Team;
use App\Models\TeamInvitation;
use App\Models\User;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    $this->user = User::factory()->create(['name' => 'Maya Okonkwo']);
    $this->environment = Environment::factory()->for(Team::factory()->withMember($this->user))->create();
    $this->url = "/environments/{$this->environment->uuid}";
    $this->loseKey = function (): void {
        $encrypter = new Encrypter(random_bytes(32), config('app.cipher'));
        Crypt::swap($encrypter);
        app()->instance('encrypter', $encrypter);
    };
    // What the watcher asks to check its token.
    $this->probe = fn (string $token) => $this->withToken($token)->get('/api/v1/ingest');
});

it('gives a member a new token, stores who did it and when, and touches no other environment', function (): void {
    $this->travelTo('2026-03-14 09:30:00');
    $old = $this->environment->token;
    $other = Environment::factory()->for($this->environment->team)->create();
    $row = fn (Environment $environment): array => (array) DB::table('environments')->find($environment->id);
    $before = [$row($this->environment), $row($other)];

    $this->actingAs($this->user)->post("{$this->url}/token")
        ->assertRedirect("{$this->url}/settings")
        ->assertInertiaFlash('notice', 'The token is rotated. Give the app the new one, as described below the token.');

    $token = $this->environment->fresh()->token;

    expect($token)->toMatch('/^ldr_[A-Za-z0-9]{48}$/')->not->toBe($old)
        ->and($row($this->environment))->toBe([
            ...$before[0],
            'token_hash' => hash('sha256', $token),
            'token' => $row($this->environment)['token'],
            'updated_at' => '2026-03-14 09:30:00',
            'token_rotated_at' => '2026-03-14 09:30:00',
            'token_rotated_by' => $this->user->id,
        ])
        ->and($row($this->environment)['token'])->not->toContain($token)
        ->and($row($other))->toBe($before[1]);

    $this->get("{$this->url}/settings")->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('token', $token)
        ->where('rotation', ['at' => '2026-03-14T09:30:00.000000Z', 'by' => 'Maya Okonkwo']));
});

it('works, and opens the page, after APP_KEY is lost', function (): void {
    ($this->loseKey)();
    $this->actingAs($this->user);

    $this->get("{$this->url}/settings")->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('token', null));

    $this->post("{$this->url}/token")->assertRedirect("{$this->url}/settings");

    $token = $this->environment->fresh()->token;
    $this->get("{$this->url}/settings")
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('token', $token));
    ($this->probe)($token)->assertNoContent();
});

it('reads the token of an invitation the same way', function (): void {
    $invitation = TeamInvitation::factory()->create()->fresh();
    expect($invitation->readableToken())->toBe($invitation->token);

    ($this->loseKey)();
    expect($invitation->fresh()->readableToken())->toBeNull();
});

it('goes on naming the day when the account of who did it is gone', function (): void {
    $this->travelTo('2026-03-14 09:30:00');
    $colleague = User::factory()->create();
    $this->environment->team->users()->attach($colleague, ['role' => 'member']);
    $this->actingAs($colleague)->post("{$this->url}/token");
    $colleague->delete();

    $this->flushSession()->actingAs($this->user)->get("{$this->url}/settings")
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('rotation', ['at' => '2026-03-14T09:30:00.000000Z', 'by' => null]));
});
