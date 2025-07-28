<?php

namespace App\Http\Controllers\Web\Profile;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Spatie\RouteAttributes\Attributes\Get;

class PasswordController extends Controller
{
    #[Get('/profile/password', name: 'profile.password')]
    public function index() {
        return Inertia::render('Profile/Password');
    }
}
