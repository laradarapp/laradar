<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Profile;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Spatie\RouteAttributes\Attributes\Get;

final class SettingsController extends Controller
{
    #[Get('/profile', name: 'profile.settings')]
    public function index()
    {
        return Inertia::render('Profile/Settings');
    }
}
