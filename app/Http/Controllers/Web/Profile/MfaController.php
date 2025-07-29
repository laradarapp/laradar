<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Profile;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Spatie\RouteAttributes\Attributes\Get;

final class MfaController extends Controller
{
    #[Get('/profile/2fa', name: 'profile.2fa')]
    public function index()
    {
        return Inertia::render('Profile/2FA', [
            'confirmed' => auth()->user()->hasMfa(),
        ]);
    }
}
