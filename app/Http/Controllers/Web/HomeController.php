<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Environment;
use Inertia\Inertia;
use Spatie\RouteAttributes\Attributes\Get;

class HomeController extends Controller
{
    #[Get('/', name: 'home')]
    public function index() {
        $environments = Environment::query()->orderBy('name')->paginate(25);
        return Inertia::render('Home/HomePage', ["environments" => $environments]);
    }
}
