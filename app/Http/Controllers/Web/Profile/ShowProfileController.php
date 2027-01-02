<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Profile;

use App\Actions\Auth\MakeRecoveryCodesAction;
use App\Actions\Teams\FindCurrentTeamAction;
use App\Http\Controllers\Controller;
use App\Http\Resources\TeamResource;
use App\Models\User;
use App\Services\Mail\MailService;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Request;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\RouteAttributes\Attributes\Get;

#[Middleware('auth')]
final class ShowProfileController extends Controller
{
    #[Get('/profile', name: 'profile.show')]
    public function __invoke(
        Request $request,
        #[CurrentUser] User $user,
        FindCurrentTeamAction $findCurrentTeam,
        MailService $mail,
    ): Response {
        $team = $findCurrentTeam($user, $request->session());

        return Inertia::render('Profile/Show', [
            'team' => $team === null ? null : new TeamResource($team),
            'profile' => $user->only('name', 'email'),
            'two_factor' => $user->two_factor_confirmed_at === null ? null : [
                'since' => $user->two_factor_confirmed_at->toJSON(),
                'recovery_codes_left' => count($user->two_factor_recovery_codes ?? []),
                'recovery_codes_total' => MakeRecoveryCodesAction::NUMBER,
            ],
            'alerts' => [
                'environments' => DB::table('alert_subscriptions')->where('user_id', $user->id)->count(),
                'is_mail_on' => $mail->isOn(),
            ],
        ]);
    }
}
