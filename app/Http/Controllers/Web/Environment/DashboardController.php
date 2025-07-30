<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Environment;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Spatie\RouteAttributes\Attributes\Get;

final class DashboardController extends Controller
{
    #[Get('/environment/{environment:id}/dashboard', name: 'environment.dashboard')]
    public function index()
    {
        return Inertia::render('Environment/Dashboard');
    }
}
