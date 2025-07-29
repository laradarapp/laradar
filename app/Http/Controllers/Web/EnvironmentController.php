<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Environment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Spatie\RouteAttributes\Attributes\Delete;
use Spatie\RouteAttributes\Attributes\Patch;
use Spatie\RouteAttributes\Attributes\Post;

class EnvironmentController extends Controller
{
    #[Post("/environment")]
    public function create(Request $request)
    {
        Log::info("Here 1");
        $data = $request->validate([
            'name' => 'required|string|max:50',
            'classification' => 'required|string|max:50',
            'base_url' => 'nullable|url|max:255',
        ]);

        Log::info("Here 2");

        $environment = Environment::create([
            ...$data,
            'token' => Environment::generateToken()
        ]);

        return response()->json([
            "id" => $environment->id,
            "token" => $environment->token,
        ]);
    }

    #[Patch("/environment/{environment:id}")]
    public function update(Request $request, Environment $environment)
    {
        $data = $request->validate([
            'name' => 'required|string|max:50',
            'classification' => 'required|string|max:50',
            'base_url' => 'nullable|url|max:255',
        ]);

        $environment->update($data);
        return response()->json($environment);
    }

    #[Delete("/environment/{environment:id}")]
    public function delete() {

    }
}
