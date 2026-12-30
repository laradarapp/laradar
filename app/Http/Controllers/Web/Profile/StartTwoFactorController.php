<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Profile;

use App\Actions\Auth\ConfirmPasswordAction;
use App\Actions\Auth\StartTwoFactorAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Profile\ConfirmPasswordRequest;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Inertia\Inertia;
use Spatie\RouteAttributes\Attributes\Post;

#[Middleware('auth')]
final class StartTwoFactorController extends Controller
{
    #[Post('/profile/two-factor', name: 'profile.two-factor.store')]
    public function __invoke(
        ConfirmPasswordRequest $request,
        #[CurrentUser] User $user,
        ConfirmPasswordAction $confirmPassword,
        StartTwoFactorAction $startTwoFactor,
    ): RedirectResponse {
        $confirmPassword($user, $request->validated('password'), 'password');
        $setup = $startTwoFactor($user);

        // Flash data reaches the page once, and is not kept in the history of the browser.
        Inertia::flash('two_factor_setup', ['secret' => $setup->secret, 'qr_code' => $setup->qrCode]);

        return to_route('profile.show');
    }
}
