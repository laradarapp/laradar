<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Invitations;

use App\Actions\Teams\AcceptInvitationAction;
use App\Actions\Teams\FindCurrentTeamAction;
use App\Actions\Teams\FindInvitationAction;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Spatie\RouteAttributes\Attributes\Post;

#[Middleware('auth')]
final class JoinTeamController extends Controller
{
    #[Post('/invitations/{token}/membership', name: 'invitations.join')]
    public function __invoke(
        Request $request,
        string $token,
        #[CurrentUser] User $user,
        FindInvitationAction $findInvitation,
        AcceptInvitationAction $acceptInvitation,
    ): RedirectResponse {
        $invitation = $findInvitation($token);
        abort_if($invitation !== null && $invitation->email !== $user->email, 403);

        $team = $invitation === null ? null : $acceptInvitation($invitation->id, $user);

        if ($team === null) {
            return to_route('invitations.show', $token);
        }

        // The user may do more from now on, so a copy of the old session must not.
        $request->session()->regenerate(destroy: true);
        $request->session()->put(FindCurrentTeamAction::SESSION_KEY, $team->id);

        return to_route('home');
    }
}
