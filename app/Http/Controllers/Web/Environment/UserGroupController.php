<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Environment;

use App\Actions\Activities\Charts\UserChartsAction;
use App\Actions\Activities\Tables\UsersTableAction;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Spatie\RouteAttributes\Attributes\Get;
use Spatie\RouteAttributes\Attributes\Prefix;

#[Prefix('/environment/{environment:id}/users')]
final class UserGroupController extends Controller
{
    #[Get('/', name: 'environment.users')]
    public function __invoke(
        string $environment,
        Request $request,
        UsersTableAction $dataAction
    ) {
        return Inertia::render('Environment/Events/Index', [
            'title' => 'Users',
            'analyticsUrl' => route('environment.charts.users', ['environment' => $environment]),
            'namePlural' => 'users',
            'nameSingular' => 'user',
            'tableData' => $dataAction->handle(
                sortBy: $request->get('sortBy') ?? null,
                search: $request->get('search') ?? null,
                sortDir: $request->get('sortDir') ?? null,
            ),
        ]);
    }
}
