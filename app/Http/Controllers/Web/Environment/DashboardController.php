<?php

namespace App\Http\Controllers\Web\Environment;

use App\Http\Controllers\Controller;
use App\Models\Environment;
use Inertia\Inertia;
use Spatie\RouteAttributes\Attributes\Get;

class DashboardController extends Controller
{
    #[Get("/dashboard", name: "environment.dashboard")]
    public function index() {
        $environments = Environment::paginate(25);
        return Inertia::render("Home/HomePage", ['environments' => $environments]);
    }
}
