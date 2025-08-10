<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Environment\Settings;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Spatie\RouteAttributes\Attributes\Get;
use Spatie\RouteAttributes\Attributes\Prefix;

#[Prefix('/environment/{environment:id}/settings')]
final class SettingsController extends Controller
{
    #[Get('/', name: 'environment.settings')]
    public function __invoke()
    {
        $environment = app('current.environment');

        return Inertia::render('Environment/Settings', ['token' => $environment->token]);
    }
}
