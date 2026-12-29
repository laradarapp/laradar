<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\RouteAttributes\Attributes\Get;

#[Middleware('guest')]
final class ShowLoginController extends Controller
{
    #[Get('/login', name: 'login')]
    public function __invoke(): Response
    {
        return Inertia::render('Auth/Login');
    }
}
