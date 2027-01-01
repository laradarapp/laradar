<?php

declare(strict_types=1);

use App\Models\Environment;
use App\Models\Team;
use App\Models\User;
use Illuminate\Testing\TestResponse;
use Inertia\Inertia;

beforeEach(function (): void {
    $this->user = User::factory()->create();
    $this->environment = Environment::factory()->for(Team::factory()->withMember($this->user))->create();
    $this->expectHeaders = fn (TestResponse $response): TestResponse => $response
        ->assertHeader('Content-Security-Policy', "frame-ancestors 'none'")
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Referrer-Policy', 'same-origin');
});

it('sets the headers on every answer, errors included', function (string $uri, int $status): void {
    ($this->expectHeaders)($this->get($uri)->assertStatus($status));
})->with([
    'a page' => ['/login', 200],
    'a redirect' => ['/', 302],
    'an address that does not exist' => ['/nothing', 404],
    'the health check' => ['/up', 200],
    'a refused ingest' => ['/api/v1/ingest', 401],
]);

it('sets them on the answer to a body that is refused before any route', function (): void {
    ($this->expectHeaders)($this->call('POST', '/login', server: ['CONTENT_LENGTH' => (string) PHP_INT_MAX])->assertStatus(413));
});

it('asks browsers to stay on HTTPS only over HTTPS', function (): void {
    $this->get('https://localhost/login')->assertHeader('Strict-Transport-Security', 'max-age=31536000');
    $this->get('http://localhost/login')->assertHeaderMissing('Strict-Transport-Security');
});

it('lets no browser keep a page of somebody who is signed in, and the page works as before', function (): void {
    $url = "/environments/{$this->environment->uuid}/requests";

    $this->actingAs($this->user);
    $page = ($this->expectHeaders)($this->get($url)->assertOk());
    // Known since that page.
    $inertia = ['X-Inertia' => 'true', 'X-Inertia-Version' => Inertia::getVersion()];
    $visit = $this->get($url, $inertia)->assertOk()->assertHeader('X-Inertia', 'true');
    $deferred = $this->get($url, [
        ...$inertia, 'X-Inertia-Partial-Component' => 'Events/Requests', 'X-Inertia-Partial-Data' => 'summary,chart,table',
    ])->assertOk()->assertJsonPath('props.summary.events', 0);
    // The browser loads the page again when its assets are older.
    $outdated = $this->get($url, [...$inertia, 'X-Inertia-Version' => 'older'])->assertStatus(409)->assertHeader('X-Inertia-Location');
    $forbidden = $this->get('/environments/'.Environment::factory()->create()->uuid.'/requests')->assertForbidden();

    foreach ([$page, $visit, $deferred, $outdated, $forbidden] as $response) {
        expect($response->headers->get('Cache-Control'))->toContain('no-store');
    }
});

it('leaves the caching of everything else as it was', function (string $uri): void {
    expect($this->get($uri)->headers->get('Cache-Control'))->not->toContain('no-store');
})->with(['/login', '/up', '/api/v1/ingest']);

it('answers an accepted token as before', function (): void {
    $token = $this->environment->readableToken();

    $response = $this->get('/api/v1/ingest', ['Authorization' => "Bearer {$token}"])->assertNoContent();

    expect($response->headers->get('Cache-Control'))->not->toContain('no-store');
});
