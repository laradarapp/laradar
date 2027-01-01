<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\DTOs\Auth\LoginDto;
use App\Models\User;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Checks an address and password. It signs nobody in: that is for SignInAction, which may ask for a code first.
 */
final readonly class LoginAction
{
    /**
     * For one network, whatever addresses it tries. Only failures count, so an office behind one address can log in at the
     * same time, and 50 of its people may mistype within ten minutes. It leaves somebody who guesses 7,200 attempts a day.
     */
    private const int NETWORK_ATTEMPTS = 50;

    private const int NETWORK_SECONDS = 600;

    public function __construct(
        private Hasher $hasher,
        private LimitAttemptsAction $limitAttempts,
    ) {}

    /**
     * @throws ValidationException
     */
    public function __invoke(LoginDto $dto): User
    {
        $key = "login:{$dto->email}|{$dto->ipAddress}";
        ($this->limitAttempts)($key, 'email');
        // After the other, so that what that one refuses does not count for everybody else there.
        $networkKey = "login:{$this->network($dto->ipAddress)}";
        ($this->limitAttempts)($networkKey, 'email', self::NETWORK_ATTEMPTS, self::NETWORK_SECONDS);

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

        $this->limitAttempts->clear($key);
        // Not cleared: an account of one's own would otherwise give new attempts at the others.
        $this->limitAttempts->takeBack($networkKey, self::NETWORK_SECONDS);

        return $user;
    }

    /**
     * An IPv4 address, or the first 64 bits of an IPv6 address, within which a single computer can choose any other.
     */
    private function network(string $ipAddress): string
    {
        $bytes = @inet_pton($ipAddress);

        // IPv4 within IPv6 (::ffff:192.0.2.1) is all in one such network.
        return $bytes === false || strlen($bytes) === 4 || str_starts_with($bytes, str_repeat("\0", 10)."\xff\xff")
            ? $ipAddress
            : inet_ntop(substr($bytes, 0, 8).str_repeat("\0", 8)).'/64';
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
