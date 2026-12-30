<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Profile;

use App\Actions\Auth\ConfirmPasswordAction;
use App\Actions\Auth\RenewRecoveryCodesAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Profile\ConfirmPasswordRequest;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Inertia\Inertia;
use Spatie\RouteAttributes\Attributes\Post;

#[Middleware('auth')]
final class RenewRecoveryCodesController extends Controller
{
    #[Post('/profile/recovery-codes', name: 'profile.recovery-codes.store')]
    public function __invoke(
        ConfirmPasswordRequest $request,
        #[CurrentUser] User $user,
        ConfirmPasswordAction $confirmPassword,
        RenewRecoveryCodesAction $renewRecoveryCodes,
    ): RedirectResponse {
        $confirmPassword($user, $request->validated('password'), 'password');

        // The page gets them once.
        Inertia::flash('recovery_codes', $renewRecoveryCodes($user));

        return to_route('profile.show');
    }
}
