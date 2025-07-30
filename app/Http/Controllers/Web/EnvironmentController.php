<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Environment;
use Illuminate\Http\Request;
use Spatie\RouteAttributes\Attributes\Delete;
use Spatie\RouteAttributes\Attributes\Patch;
use Spatie\RouteAttributes\Attributes\Post;

final class EnvironmentController extends Controller
{
    #[Post('/environment')]
    public function create(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:50',
            'classification' => 'required|string|max:50',
            'base_url' => 'nullable|url|max:255',
        ]);

        $environment = Environment::create([
            ...$data,
            'token' => Environment::generateToken(),
        ]);

        if ($request->header('X-Inertia')) {
            return redirect()->back()->with('success', 'Environment created successfully')->with('environment', [
                'id' => $environment->id,
                'token' => $environment->token,
            ]);
        }

        return response()->json([
            'id' => $environment->id,
            'token' => $environment->token,
        ]);
    }

    #[Patch('/environment/{environment:id}')]
    public function update(Request $request, Environment $environment)
    {
        $data = $request->validate([
            'name' => 'required|string|max:50',
            'classification' => 'required|string|max:50',
            'base_url' => 'nullable|url|max:255',
        ]);

        $environment->update($data);

        if ($request->header('X-Inertia')) {
            return redirect()->back()->with('success', 'Environment updated successfully');
        }

        return response()->json($environment);
    }

    #[Delete('/environment/{environment:id}')]
    public function delete(Request $request, Environment $environment)
    {
        $environment->delete();

        if ($request->header('X-Inertia')) {
            return redirect()->back()->with('success', 'Environment deleted successfully');
        }

        return response()->json(['status' => 'deleted']);
    }
}
