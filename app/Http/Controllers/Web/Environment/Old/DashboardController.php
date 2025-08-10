<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Environment\Old;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Spatie\RouteAttributes\Attributes\Get;
use Spatie\RouteAttributes\Attributes\Prefix;

#[Prefix('/environment/{environment:id}/')]
final class DashboardController extends Controller
{
    #[Get('dashboard', name: 'environment.dashboard')]
    public function index()
    {
        return Inertia::render('Environment/Dashboard');
    }
}
