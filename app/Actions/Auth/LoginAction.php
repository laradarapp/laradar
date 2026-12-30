<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\DTOs\Auth\LoginDto;
use App\Models\User;
use Illuminate\Container\Attributes\Auth;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final readonly class LoginAction
{
    public function __construct(
        #[Auth] private StatefulGuard $guard,
        private Hasher $hasher,
        private LimitAttemptsAction $limitAttempts,
    ) {}

    /**
     * @throws ValidationException
     */
    public function __invoke(LoginDto $dto): void
    {
        $key = "login:{$dto->email}|{$dto->ipAddress}";
        ($this->limitAttempts)($key, 'email');

        $user = $this->userWithPassword($dto);

        // One message for both cases, so it does not reveal which addresses have an account.
        if ($user === null) {
            throw ValidationException::withMessages([
                'email' => 'That email address and password do not match an account.',
            ]);
        }

        if ($this->hasher->needsRehash($user->password)) {
            $user->update(['password' => $dto->password]);
        }

        $this->guard->login($user);
        $this->limitAttempts->clear($key);
    }

    /**
     * Does the work of one hash whether or not the address has an account, because the time taken would
     * otherwise tell. The guard's attempt() only hides that on servers that hash within 200 ms.
     */
    private function userWithPassword(LoginDto $dto): ?User
    {
        $user = User::query()->where('email', $dto->email)->first();

        if ($user === null) {
            $this->hasher->make(Str::random());

            return null;
        }

        return $this->hasher->check($dto->password, $user->password) ? $user : null;
    }
}
