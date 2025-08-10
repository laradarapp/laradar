<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Environment;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Spatie\RouteAttributes\Attributes\Get;
use Spatie\RouteAttributes\Attributes\Prefix;

#[Prefix('/environment/{environment:id}/')]
final class DashboardController extends Controller
{
    #[Get('dashboard', name: 'environment.dashboard')]
    public function __invoke(string $environment)
    {
        $links = ['environment' => $environment];
        return Inertia::render('Environment/Dashboard', [
            'charts' => [
                ['title' => 'Activity', 'url' => route('environment.charts.dashboard.activity', $links)],
                ['title' => 'Jobs', 'url' => route('environment.charts.dashboard.jobs', $links)],
                ['title' => 'Application', 'url' => route('environment.charts.dashboard.exceptions', $links)],
            ]
        ]);
    }
}
