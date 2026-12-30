<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Invitations;

use App\Actions\Teams\FindInvitationAction;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\RouteAttributes\Attributes\Get;

/**
 * What the link of an invitation opens. It changes nothing, because mail scanners open links too.
 */
final class ShowInvitationController extends Controller
{
    #[Get('/invitations/{token}', name: 'invitations.show')]
    public function __invoke(Request $request, string $token, FindInvitationAction $findInvitation): Response|RedirectResponse
    {
        $invitation = $findInvitation($token);

        if ($invitation === null) {
            return Inertia::render('Invitations/Refused');
        }

        if ($request->user() !== null || User::query()->where('email', $invitation->email)->exists()) {
            return to_route('login');
        }

        return Inertia::render('Invitations/CreateAccount', [
            // For the address of the form
            'token' => $token,
            'invitation' => [
                'team' => $invitation->team->name,
                'email' => $invitation->email,
                'role' => $invitation->role->value,
                // Null when their account is gone.
                'invited_by' => $invitation->inviter?->name,
            ],
        ]);
    }
}
