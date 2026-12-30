<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Environments;

use App\Actions\Auth\ConfirmPasswordAction;
use App\Actions\Environments\DeleteEnvironmentAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Environments\DeleteEnvironmentRequest;
use App\Models\Environment;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Attributes\Controllers\Authorize;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Inertia\Inertia;
use Spatie\RouteAttributes\Attributes\Delete;

#[Middleware('auth')]
#[Authorize('delete', 'environment')]
final class DeleteEnvironmentController extends Controller
{
    #[Delete('/environments/{environment}', name: 'environments.destroy')]
    public function __invoke(
        DeleteEnvironmentRequest $request,
        Environment $environment,
        #[CurrentUser] User $user,
        ConfirmPasswordAction $confirmPassword,
        DeleteEnvironmentAction $deleteEnvironment,
    ): RedirectResponse {
        $confirmPassword($user, $request->validated('password'), 'password');
        $deleteEnvironment($environment);

        // The same whether or not ClickHouse could be asked.
        Inertia::flash('notice', "{$environment->name}, {$environment->classification} is deleted. "
            .'Removing its events from storage can take up to 90 days.');

        return to_route('home');
    }
}
