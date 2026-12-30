<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Environments;

use App\Actions\Environments\UpdateEnvironmentAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Environments\UpdateEnvironmentRequest;
use App\Models\Environment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Attributes\Controllers\Authorize;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Inertia\Inertia;
use Spatie\RouteAttributes\Attributes\Put;

#[Middleware('auth')]
#[Authorize('update', 'environment')]
final class UpdateEnvironmentController extends Controller
{
    #[Put('/environments/{environment}', name: 'environments.update')]
    public function __invoke(
        UpdateEnvironmentRequest $request,
        Environment $environment,
        UpdateEnvironmentAction $updateEnvironment,
    ): RedirectResponse {
        $updateEnvironment($environment, $request->toDto());

        Inertia::flash('notice', 'The names are saved.');

        return to_route('environments.settings', $environment);
    }
}
