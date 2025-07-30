<?php

namespace App\Http\Controllers\Web\Environment;

use App\Http\Controllers\Controller;
use App\Models\Environment;
use Inertia\Inertia;
use Spatie\RouteAttributes\Attributes\Delete;
use Spatie\RouteAttributes\Attributes\Get;

class SettingsController extends Controller
{
    #[Get('/environment/{environment:id}/settings', name: 'environment.settings')]
    public function index()
    {
        $environment = app('current.environment');
        return Inertia::render('Environment/Settings', ['token' => '12334']);
    }

    #[Get('/environment/{environment:id}/settings/token', name: 'environment.settings.token')]
    public function getToken()
    {
        $environment = app('current.environment');
        return response()->json(['token' => $environment->token]);
    }

    #[Delete('/environment/{environment:id}/settings/token', name: 'settings.token')]
    public function deleteToken()
    {

    }
}
