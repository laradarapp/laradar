<?php

declare(strict_types=1);

namespace App\Actions\Teams;

use App\Actions\Auth\LimitAttemptsAction;
use App\DTOs\Teams\InviteMemberDto;
use App\Enums\TeamRole;
use App\Models\Team;
use App\Models\User;
use App\Services\Mail\MailService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Invites an address to a team, and mails the link if it can. An earlier invitation of the address stops working.
 */
final readonly class InviteMemberAction
{
    private const int TOKEN_CHARACTERS = 48;

    private const int VALID_DAYS = 7;

    /** In an hour and by one person. Each can send a mail with the name of the team to any address. */
    private const int INVITATIONS = 20;

    private const int HOUR_IN_SECONDS = 3_600;

    public function __construct(private MailService $mail, private LimitAttemptsAction $limitAttempts) {}

    /**
     * @return bool whether the link was mailed. The invitation is there either way
     *
     * @throws ValidationException if the address belongs to a member, or after too many invitations
     */
    public function __invoke(Team $team, User $inviter, InviteMemberDto $dto): bool
    {
        ($this->limitAttempts)(
            "invite:{$inviter->id}", 'email', self::INVITATIONS, self::HOUR_IN_SECONDS, 'You have made too many invitations. Try again in',
        );

        $token = Str::random(self::TOKEN_CHARACTERS);

        DB::transaction(function () use ($team, $inviter, $dto, $token): void {
            // Of two invitations at once, the second must see the first. Joining takes the same lock.
            $team = Team::query()->lockForUpdate()->findOrFail($team->id);

            if ($team->users()->where('email', $dto->email)->exists()) {
                throw ValidationException::withMessages(['email' => "{$dto->email} is already in this team."]);
            }

            // An expired one as well: a team has one invitation for each address.
            $team->invitations()->where('email', $dto->email)->delete();
            $team->invitations()->create([
                'email' => $dto->email,
                'role' => $dto->role,
                'token_hash' => hash('sha256', $token),
                'token' => $token,
                'invited_by' => $inviter->id,
                'expires_at' => now()->addDays(self::VALID_DAYS),
            ]);
        });

        // After the lock is released, because a mail server can take seconds.
        $role = $dto->role === TeamRole::Owner ? 'an owner' : 'a member';

        return $this->mail->send(
            to: $dto->email,
            subject: "Join {$team->name} on Laradar",
            heading: "Join {$team->name}",
            paragraph: "{$inviter->name} invited you as {$role}. Laradar shows what the team's applications are doing.",
            button: 'Accept invitation',
            link: $this->mail->link('invitations.show', ['token' => $token]),
            note: 'The link works once, for seven days. If you did not expect it, you can ignore this mail.',
        );
    }
}
