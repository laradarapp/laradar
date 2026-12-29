<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\DTOs\Auth\LoginDto;
use Illuminate\Cache\RateLimiter;
use Illuminate\Container\Attributes\Auth;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Validation\ValidationException;

final readonly class LoginAction
{
    private const int MAX_ATTEMPTS = 5;

    private const int DECAY_SECONDS = 60;

    public function __construct(
        #[Auth] private StatefulGuard $guard,
        private RateLimiter $limiter,
    ) {}

    /**
     * @throws ValidationException
     */
    public function __invoke(LoginDto $dto): void
    {
        $key = "login:{$dto->email}|{$dto->ipAddress}";

        // Counting before checking the password means parallel attempts cannot slip past the limit.
        if ($this->limiter->hit($key, self::DECAY_SECONDS) > self::MAX_ATTEMPTS) {
            throw ValidationException::withMessages([
                'email' => "Too many attempts. Try again in {$this->limiter->availableIn($key)} seconds.",
            ]);
        }

        // One message for both cases, so it does not reveal which addresses have an account.
        if (! $this->guard->attempt(['email' => $dto->email, 'password' => $dto->password])) {
            throw ValidationException::withMessages([
                'email' => 'That email address and password do not match an account.',
            ]);
        }

        $this->limiter->clear($key);
    }
}
