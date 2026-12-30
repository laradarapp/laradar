<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Profile;

use App\Actions\Auth\ConfirmTwoFactorAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Profile\ConfirmTwoFactorRequest;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Inertia\Inertia;
use Spatie\RouteAttributes\Attributes\Post;

#[Middleware('auth')]
final class ConfirmTwoFactorController extends Controller
{
    #[Post('/profile/two-factor/confirmation', name: 'profile.two-factor.confirm')]
    public function __invoke(
        ConfirmTwoFactorRequest $request,
        #[CurrentUser] User $user,
        ConfirmTwoFactorAction $confirmTwoFactor,
    ): RedirectResponse {
        // As with the setup, the page gets them once.
        Inertia::flash('recovery_codes', $confirmTwoFactor($user, $request->validated('code')));

        return to_route('profile.show');
    }
}
