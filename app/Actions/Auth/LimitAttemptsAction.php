<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use Illuminate\Cache\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Allows five attempts a minute at something that can be guessed. Call it before checking the attempt: parallel ones
 * could otherwise slip past the limit.
 */
final readonly class LimitAttemptsAction
{
    private const int MAX_ATTEMPTS = 5;

    private const int DECAY_SECONDS = 60;

    public function __construct(private RateLimiter $limiter) {}

    /**
     * @param  string  $key  what is attempted, and by whom
     * @param  string  $field  the form field that shows the refusal
     *
     * @throws ValidationException
     */
    public function __invoke(string $key, string $field): void
    {
        $key = $this->hash($key);

        if ($this->limiter->hit($key, self::DECAY_SECONDS) > self::MAX_ATTEMPTS) {
            throw ValidationException::withMessages([
                $field => "Too many attempts. Try again in {$this->limiter->availableIn($key)} seconds.",
            ]);
        }
    }

    /**
     * Forgets the attempts, after one that was right.
     */
    public function clear(string $key): void
    {
        $this->limiter->clear($this->hash($key));
    }

    /**
     * The longest address would not fit the cache table's key column.
     */
    private function hash(string $key): string
    {
        return 'attempts:'.hash('sha256', $key);
    }
}
