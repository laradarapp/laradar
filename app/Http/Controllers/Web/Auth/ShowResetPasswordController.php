<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\RouteAttributes\Attributes\Get;

/**
 * Checks nothing, because mail scanners open links too, and changes nothing. The form tells whether the link works.
 */
#[Middleware('guest')]
final class ShowResetPasswordController extends Controller
{
    #[Get('/reset-password/{token}', name: 'password.reset')]
    public function __invoke(Request $request, string $token): Response
    {
        $email = $request->query('email');

        return Inertia::render('Auth/ResetPassword', [
            'token' => $token,
            'email' => is_string($email) ? $email : '',
        ]);
    }
}
