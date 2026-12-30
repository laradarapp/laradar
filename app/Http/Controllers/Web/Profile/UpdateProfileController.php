<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Profile;

use App\Actions\Auth\ConfirmPasswordAction;
use App\Actions\Auth\UpdateProfileAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Profile\UpdateProfileRequest;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Inertia\Inertia;
use Spatie\RouteAttributes\Attributes\Put;

#[Middleware('auth')]
final class UpdateProfileController extends Controller
{
    #[Put('/profile', name: 'profile.update')]
    public function __invoke(
        UpdateProfileRequest $request,
        #[CurrentUser] User $user,
        ConfirmPasswordAction $confirmPassword,
        UpdateProfileAction $updateProfile,
    ): RedirectResponse {
        if ($request->changesEmail()) {
            $confirmPassword($user, $request->validated('password'), 'password');
        }

        $updateProfile($user, $request->toDto());

        Inertia::flash('notice', 'Your details are saved.');

        return to_route('profile.show');
    }
}
