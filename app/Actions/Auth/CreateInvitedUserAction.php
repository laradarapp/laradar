<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Actions\Teams\AcceptInvitationAction;
use App\Actions\Teams\LockInvitationAction;
use App\DTOs\Auth\CreateInvitedUserDto;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Creates the account of an invited address and lets it join the team, both or neither.
 */
final readonly class CreateInvitedUserAction
{
    public function __construct(
        private LockInvitationAction $lockInvitation,
        private AcceptInvitationAction $acceptInvitation,
    ) {}

    /**
     * @return User|null null when the invitation no longer works, or its address got an account in the meantime
     */
    public function __invoke(int $invitationId, CreateInvitedUserDto $dto): ?User
    {
        try {
            return DB::transaction(function () use ($invitationId, $dto): ?User {
                // Before the password is hashed, and before another submission can create the same account.
                $invitation = ($this->lockInvitation)($invitationId);

                if ($invitation === null) {
                    return null;
                }

                $user = User::create([
                    'name' => $dto->name,
                    'email' => $invitation->email,
                    'password' => $dto->password,
                ]);
                ($this->acceptInvitation)($invitation->id, $user);

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            return null;
        }
    }
}
