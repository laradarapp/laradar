<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Environment\Old;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Spatie\RouteAttributes\Attributes\Get;
use Spatie\RouteAttributes\Attributes\Prefix;

#[Prefix('/environment/{environment:id}/')]
final class SettingsController extends Controller
{
    #[Get('settings', name: 'environment.settings')]
    public function index()
    {
        $environment = app('current.environment');

        return Inertia::render('Environment/Settings', ['token' => $environment->token]);
    }
}
