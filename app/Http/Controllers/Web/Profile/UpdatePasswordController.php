<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Profile;

use App\Actions\Auth\ChangePasswordAction;
use App\Actions\Auth\ConfirmPasswordAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Profile\UpdatePasswordRequest;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Inertia\Inertia;
use Spatie\RouteAttributes\Attributes\Put;

#[Middleware('auth')]
final class UpdatePasswordController extends Controller
{
    #[Put('/profile/password', name: 'profile.password.update')]
    public function __invoke(
        UpdatePasswordRequest $request,
        #[CurrentUser] User $user,
        ConfirmPasswordAction $confirmPassword,
        ChangePasswordAction $changePassword,
    ): RedirectResponse {
        $confirmPassword($user, $request->validated('current_password'), 'current_password');
        $changePassword($user, $request->toDto());

        $request->session()->regenerate(destroy: true);

        Inertia::flash('notice', 'Your password is changed. You are logged out everywhere else.');

        return to_route('profile.show');
    }
}
