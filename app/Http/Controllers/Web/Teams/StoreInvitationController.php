<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Teams;

use App\Actions\Teams\InviteMemberAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Teams\StoreInvitationRequest;
use App\Models\Team;
use App\Models\User;
use App\Services\Mail\MailService;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Attributes\Controllers\Authorize;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Inertia\Inertia;
use Spatie\RouteAttributes\Attributes\Post;

#[Middleware('auth')]
#[Authorize('manageMembers', 'team')]
final class StoreInvitationController extends Controller
{
    #[Post('/teams/{team}/invitations', name: 'invitations.store')]
    public function __invoke(
        StoreInvitationRequest $request,
        Team $team,
        #[CurrentUser] User $user,
        InviteMemberAction $inviteMember,
        MailService $mail,
    ): RedirectResponse {
        $dto = $request->toDto();
        $isSent = $inviteMember($team, $user, $dto);

        Inertia::flash('notice', match (true) {
            $isSent => "The invitation is sent to {$dto->email}.",
            $mail->isOn() => 'The mail could not be sent. Copy the link and send it yourself.',
            default => 'Mail is off. Copy the link and send it yourself.',
        });

        return to_route('members.index', $team);
    }
}
