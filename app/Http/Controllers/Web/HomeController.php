<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Actions\Environments\SummariseReceiptsAction;
use App\Actions\Events\DeferFiguresAction;
use App\Actions\Teams\FindCurrentTeamAction;
use App\Http\Controllers\Controller;
use App\Http\Resources\EnvironmentResource;
use App\Http\Resources\TeamResource;
use App\Models\Environment;
use App\Models\User;
use App\Services\ClickHouse\TeamEnvironmentsScope;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Request;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\RouteAttributes\Attributes\Get;

#[Middleware('auth')]
final class HomeController extends Controller
{
    #[Get('/', name: 'home')]
    public function __invoke(
        Request $request,
        #[CurrentUser] User $user,
        FindCurrentTeamAction $findCurrentTeam,
        DeferFiguresAction $deferFigures,
        SummariseReceiptsAction $summariseReceipts,
    ): Response {
        $team = $findCurrentTeam($user, $request->session());

        if ($team === null) {
            return Inertia::render('Teams/Create', ['team' => null]);
        }

        return Inertia::render('Environments/Index', [
            'team' => new TeamResource($team),
            'environments' => EnvironmentResource::collection(
                Environment::query()
                    ->whereIn('team_id', $user->teams()->select('teams.id'))
                    ->withAggregate('team', 'name')
                    ->orderBy('name')
                    ->orderBy('classification')
                    ->orderBy('id')
                    ->get(),
            ),
            'retention_days' => (int) config('laradar.retention_days'),
            // By the UUID of the environment.
            ...$deferFigures(['figures' => fn (): array => $summariseReceipts(TeamEnvironmentsScope::forUser($user))]),
        ]);
    }
}
