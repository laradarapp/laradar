<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Invitations;

use App\Actions\Auth\CreateInvitedUserAction;
use App\Actions\Auth\SignInAction;
use App\Actions\Teams\FindCurrentTeamAction;
use App\Actions\Teams\FindInvitationAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Invitations\CreateInvitedAccountRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Spatie\RouteAttributes\Attributes\Post;

#[Middleware('guest')]
final class CreateInvitedAccountController extends Controller
{
    #[Post('/invitations/{token}/account', name: 'invitations.account')]
    public function __invoke(
        CreateInvitedAccountRequest $request,
        string $token,
        FindInvitationAction $findInvitation,
        CreateInvitedUserAction $createInvitedUser,
        SignInAction $signIn,
    ): RedirectResponse {
        $invitation = $findInvitation($token);
        $user = $invitation === null ? null : $createInvitedUser($invitation->id, $request->toDto());

        if ($user === null) {
            // The link says why, or asks to log in when the address has an account by now.
            return to_route('invitations.show', $token);
        }

        $signIn($user, $request->session());
        $request->session()->put(FindCurrentTeamAction::SESSION_KEY, $invitation->team_id);

        return to_route('home');
    }
}
