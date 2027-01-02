<?php

declare(strict_types=1);

use App\Actions\Alerts\UpdateSubscriptionAction;
use App\Models\Environment;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    $this->user = User::factory()->create();
    $this->colleague = User::factory()->create();
    $this->team = Team::factory()->withMember($this->user)->withMember($this->colleague)->create();
    $this->environment = Environment::factory()->for($this->team)->create();
    $this->url = "/environments/{$this->environment->uuid}/alert-subscription";
    $this->subscribers = fn (): array => DB::table('alert_subscriptions')->orderBy('user_id')->orderBy('environment_id')->get()
        ->map(fn (object $row): array => [$row->user_id, $row->environment_id])->all();
});

it('switches the alerts of an environment on and off for oneself', function (): void {
    subscribe($this->colleague, $this->environment);

    foreach ([1, 2] as $time) {
        $this->actingAs($this->user)->put($this->url, ['is_on' => true])
            ->assertRedirect("/environments/{$this->environment->uuid}/settings")
            ->assertInertiaFlash('notice', 'You will get the alerts of this environment.');
        expect(($this->subscribers)())->toBe([[$this->user->id, $this->environment->id], [$this->colleague->id, $this->environment->id]]);
    }

    $this->get("/environments/{$this->environment->uuid}/settings")
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('alerts.is_subscribed', true));

    $this->put($this->url, ['is_on' => false])->assertInertiaFlash('notice', 'You get no more alerts of this environment.');
    expect(($this->subscribers)())->toBe([[$this->colleague->id, $this->environment->id]]);
});

it('needs to know whether on or off', function (): void {
    $this->actingAs($this->user)->put($this->url)->assertSessionHasErrors('is_on');
    expect(($this->subscribers)())->toBe([]);
});

it('refuses somebody who is not in the team', function (): void {
    $this->actingAs(User::factory()->create())->put($this->url, ['is_on' => true])->assertForbidden();
    expect(($this->subscribers)())->toBe([]);
});

it('gives nothing to somebody who was removed in the meantime', function (): void {
    $this->team->users()->detach($this->user);

    app(UpdateSubscriptionAction::class)($this->environment, $this->user, true);

    expect(($this->subscribers)())->toBe([]);
});

it('switches everything off from the profile, for oneself only', function (): void {
    $second = Environment::factory()->for(Team::factory()->withMember($this->user))->create();
    subscribe($this->user, $this->environment, $second);
    subscribe($this->colleague, $this->environment);

    $shown = fn (int $number) => $this->actingAs($this->user)->get('/profile')->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('alerts', ['environments' => $number, 'is_mail_on' => false]));

    $shown(2);
    $this->delete('/profile/alert-subscriptions')->assertRedirect('/profile')->assertInertiaFlash('notice', 'All your alerts are switched off.');
    $shown(0);

    expect(($this->subscribers)())->toBe([[$this->colleague->id, $this->environment->id]]);
});

it('asks a guest to log in', function (): void {
    $this->delete('/profile/alert-subscriptions')->assertRedirect('/login');
});
