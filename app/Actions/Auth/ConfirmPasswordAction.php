<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Models\User;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Validation\ValidationException;

/**
 * Returns only if this is the password of the signed-in user, for what an unattended browser must not be able to do.
 */
final readonly class ConfirmPasswordAction
{
    public function __construct(private LimitAttemptsAction $limitAttempts, private Hasher $hasher) {}

    /**
     * @param  string  $field  the form field that shows the refusal
     *
     * @throws ValidationException
     */
    public function __invoke(User $user, string $password, string $field): void
    {
        $key = "password:{$user->id}";
        ($this->limitAttempts)($key, $field);

        if (! $this->hasher->check($password, $user->password)) {
            throw ValidationException::withMessages([$field => 'That is not your password.']);
        }

        $this->limitAttempts->clear($key);
    }
}
