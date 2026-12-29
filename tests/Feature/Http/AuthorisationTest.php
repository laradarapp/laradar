<?php

declare(strict_types=1);

use App\Enums\TeamRole;
use App\Models\Environment;
use App\Models\Team;
use App\Models\User;
use Illuminate\Routing\Route as RegisteredRoute;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\ExpectationFailedException;

/**
 * Every address that answers without a login. Adding one here is a decision, not a formality.
 */
const PUBLIC_ROUTES = [
    'api/v1/ingest', // authenticates by ingest token
    'login',
    'storage/{path}', // Laravel's own, for signed addresses only
    'up',
];

/**
 * @return list<array{string, string}> the method and address of every matching route
 */
function requestsFor(callable $filter): array
{
    $environment = Environment::factory()->create();

    $requests = [];

    foreach (Route::getRoutes()->getRoutes() as $route) {
        if (! $filter($route)) {
            continue;
        }

        $uri = strtr($route->uri(), ['{team}' => $environment->team->id, '{environment}' => $environment->uuid]);

        expect(str_contains($uri, '{'))->toBeFalse("This test cannot fill in the parameters of {$route->uri()}.");

        foreach (array_diff($route->methods(), ['HEAD']) as $method) {
            $requests[] = [$method, '/'.ltrim($uri, '/')];
        }
    }

    return $requests;
}

it('refuses a signed-in non-member on every team and environment route', function (): void {
    $user = User::factory()->create();
    Team::factory()->withMember($user, TeamRole::Owner)->create();

    $requests = requestsFor(
        fn (RegisteredRoute $route): bool => array_intersect($route->parameterNames(), ['team', 'environment']) !== [],
    );

    expect($requests)->not->toBeEmpty();

    foreach ($requests as [$method, $uri]) {
        $status = $this->actingAs($user)->call($method, $uri)->getStatusCode();

        expect($status)->toBe(403, "{$method} {$uri} answered {$status} to a non-member.");
    }
});

it('sends a guest to the login page from every other route', function (): void {
    $requests = requestsFor(fn (RegisteredRoute $route): bool => ! in_array($route->uri(), PUBLIC_ROUTES, true));

    expect($requests)->not->toBeEmpty();

    foreach ($requests as [$method, $uri]) {
        $response = $this->call($method, $uri);

        expect($response->headers->get('Location'))->toBe(url('/login'), "{$method} {$uri} answered a guest.");
    }
});

it('fails for a route whose parameters it cannot fill in', function (): void {
    Route::get('/teams/{team}/things/{thing}', fn (): string => '');

    requestsFor(fn (RegisteredRoute $route): bool => in_array('thing', $route->parameterNames(), true));
})->throws(ExpectationFailedException::class, 'This test cannot fill in the parameters of teams/{team}/things/{thing}.');
