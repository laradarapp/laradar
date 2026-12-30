<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Environments;

use App\Http\Controllers\Controller;
use App\Http\Resources\EnvironmentResource;
use App\Http\Resources\TeamResource;
use App\Models\Environment;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Routing\Attributes\Controllers\Authorize;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\RouteAttributes\Attributes\Get;

#[Middleware('auth')]
#[Authorize('view', 'environment')]
final class ShowEnvironmentSettingsController extends Controller
{
    #[Get('/environments/{environment}/settings', name: 'environments.settings')]
    public function __invoke(Environment $environment, #[CurrentUser] User $user): Response
    {
        return Inertia::render('Environments/Settings', [
            'team' => new TeamResource($environment->team),
            'environment' => new EnvironmentResource($environment),
            'can_delete' => $user->can('delete', $environment),
            'token' => $environment->readableToken(),
            'rotation' => $environment->token_rotated_at === null ? null : [
                'at' => $environment->token_rotated_at->toJSON(),
                // Null once their account is gone.
                'by' => $environment->tokenRotator?->name,
            ],
            // For the watcher. Not the host of this request, which a proxy may have changed.
            'server_url' => rtrim(config('app.url'), '/'),
        ]);
    }
}
