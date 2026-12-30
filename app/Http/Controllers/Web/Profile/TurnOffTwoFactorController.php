<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Profile;

use App\Actions\Auth\ConfirmPasswordAction;
use App\Actions\Auth\TurnOffTwoFactorAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Profile\ConfirmPasswordRequest;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Inertia\Inertia;
use Spatie\RouteAttributes\Attributes\Delete;

#[Middleware('auth')]
final class TurnOffTwoFactorController extends Controller
{
    #[Delete('/profile/two-factor', name: 'profile.two-factor.destroy')]
    public function __invoke(
        ConfirmPasswordRequest $request,
        #[CurrentUser] User $user,
        ConfirmPasswordAction $confirmPassword,
        TurnOffTwoFactorAction $turnOffTwoFactor,
    ): RedirectResponse {
        $confirmPassword($user, $request->validated('password'), 'password');
        $turnOffTwoFactor($user);

        Inertia::flash('notice', 'Two-factor login is off.');

        return to_route('profile.show');
    }
}
