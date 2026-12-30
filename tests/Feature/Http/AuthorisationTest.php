<?php

declare(strict_types=1);

use App\Enums\TeamRole;
use App\Models\Environment;
use App\Models\Team;
use App\Models\TeamInvitation;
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
 * What a member of a team may use. Every other route of a team or an environment is for its owners, so a new one that
 * nobody thought about fails the test below.
 */
const MEMBER_ROUTES = [
    'GET teams/{team}/environments',
    'POST teams/{team}/environments',
    'GET teams/{team}/environments/create',
    'GET teams/{team}/members',
    'DELETE teams/{team}/membership',
    'GET environments/{environment}/overview',
    'GET environments/{environment}/requests',
    'GET environments/{environment}/queries',
    'GET environments/{environment}/outgoing-requests',
    'GET environments/{environment}/cache',
    'GET environments/{environment}/jobs',
    'GET environments/{environment}/commands',
    'GET environments/{environment}/scheduled-tasks',
    'GET environments/{environment}/mail',
    'GET environments/{environment}/notifications',
    'GET environments/{environment}/exceptions',
    'GET environments/{environment}/logs',
    'GET environments/{environment}/users',
    'GET environments/{environment}/settings',
    'PUT environments/{environment}',
    'POST environments/{environment}/token',
];

/**
 * @return list<array{string, string, string}> the method and address of every matching route, and both as the route
 *                                             names them
 */
function requestsFor(callable $filter, ?Environment $environment = null): array
{
    $environment ??= Environment::factory()->create();
    $team = $environment->team;
    $team->users()->attach($member = User::factory()->create(), ['role' => TeamRole::Member->value]);
    $invitation = TeamInvitation::factory()->for($team)->create();

    $requests = [];

    foreach (Route::getRoutes()->getRoutes() as $route) {
        if (! $filter($route)) {
            continue;
        }

        $uri = strtr($route->uri(), [
            '{team}' => $team->id,
            '{environment}' => $environment->uuid,
            '{user}' => $member->id,
            '{invitation}' => $invitation->id,
            '{token}' => $invitation->token,
        ]);

        expect(str_contains($uri, '{'))->toBeFalse("This test cannot fill in the parameters of {$route->uri()}.");

        foreach (array_diff($route->methods(), ['HEAD']) as $method) {
            $requests[] = [$method, '/'.ltrim($uri, '/'), "{$method} {$route->uri()}"];
        }
    }

    return $requests;
}

/**
 * Not for a {token}: its pages open to anybody who has the link.
 */
function belongsToTeam(RegisteredRoute $route): bool
{
    return array_intersect($route->parameterNames(), ['team', 'environment', 'user', 'invitation']) !== [];
}

/**
 * Sends every request of a team as the owner of another one.
 */
function expectNonMembersToBeRefused(): void
{
    $user = User::factory()->create();
    Team::factory()->withMember($user, TeamRole::Owner)->create();

    $requests = requestsFor(belongsToTeam(...));

    expect($requests)->not->toBeEmpty();

    foreach ($requests as [$method, $uri, $route]) {
        $status = test()->actingAs($user)->call($method, $uri)->getStatusCode();

        expect($status)->toBe(403, "{$route} answered {$status} to a non-member.");
    }
}

/**
 * Sends every request of a team as one of its members, except the changes that a member may make.
 */
function expectMembersToReachOnlyTheirRoutes(): void
{
    $user = User::factory()->create();
    $environment = Environment::factory()->for(Team::factory()->withMember($user))->create();
    $requests = requestsFor(belongsToTeam(...), $environment);

    expect($requests)->not->toBeEmpty();

    foreach ($requests as [$method, $uri, $route]) {
        $isForMembers = in_array($route, MEMBER_ROUTES, true);

        if ($isForMembers && $method !== 'GET') {
            continue;
        }

        $status = test()->actingAs($user)->call($method, $uri)->getStatusCode();

        expect($status === 403)->toBe(! $isForMembers, "{$route} answered {$status} to a member.");
    }
}

it('refuses a signed-in non-member on every team and environment route', function (): void {
    expectNonMembersToBeRefused();
});

it('refuses a member on every team and environment route that is not listed for members', function (): void {
    expectMembersToReachOnlyTheirRoutes();
});

it('fails for a route that lets members in and is not listed', function (): void {
    Route::middleware(['web', 'auth', 'can:view,team'])->get('/teams/{team}/things', fn (Team $team): string => '');

    expectMembersToReachOnlyTheirRoutes();
})->throws(ExpectationFailedException::class, 'GET teams/{team}/things answered 200 to a member.');

it('also walks routes that name only a user or an invitation', function (string $uri): void {
    Route::middleware(['web', 'auth'])->get("/{$uri}", fn (): string => '');

    expect(expectNonMembersToBeRefused(...))
        ->toThrow(ExpectationFailedException::class, "GET {$uri} answered 200 to a non-member.")
        ->and(expectMembersToReachOnlyTheirRoutes(...))
        ->toThrow(ExpectationFailedException::class, "GET {$uri} answered 200 to a member.");
})->with(['people/{user}', 'invited/{invitation}']);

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
