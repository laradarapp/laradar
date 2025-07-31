<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Environment;
use Spatie\RouteAttributes\Attributes\Post;

final class AgentAuthController extends Controller
{
    #[Post('agent-auth')]
    public function index()
    {
        /** @var Environment $environment */
        $environment = app('current.environment');

        return response()->json([
            'token' => $environment->token,
            'expires_in' => time() + 60,
            'refresh_in' => time() + 60,
            'ingest_url' => config('app.url').'/api/ingest',
        ]);
    }
}
