<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Environment\Settings;

use App\Http\Controllers\Controller;
use App\Models\Environment;
use Spatie\RouteAttributes\Attributes\Delete;
use Spatie\RouteAttributes\Attributes\Get;
use Spatie\RouteAttributes\Attributes\Prefix;

#[Prefix('/environment/{environment:id}/settings/')]
final class TokenController extends Controller
{
    #[Get('token')]
    public function index()
    {
        $environment = app('current.environment');

        return response()->json(['token' => $environment->token]);
    }

    #[Delete('token')]
    public function delete()
    {
        $environment = app('current.environment');
        $environment->update(['token' => Environment::generateToken()]);

        return response()->json(['token' => $environment->token]);
    }
}
