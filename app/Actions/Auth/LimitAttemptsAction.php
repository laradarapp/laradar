<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use Illuminate\Cache\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Allows so many attempts in a time, five a minute unless the caller says otherwise. Call it before checking the attempt:
 * parallel ones could otherwise slip past the limit.
 */
final readonly class LimitAttemptsAction
{
    private const int MAX_ATTEMPTS = 5;

    private const int DECAY_SECONDS = 60;

    public function __construct(private RateLimiter $limiter) {}

    /**
     * @param  string  $key  what is attempted, and by whom
     * @param  string  $field  the form field that shows the refusal
     * @param  int  $seconds  how long an attempt counts, from the first one on
     * @param  string  $refusal  what is said before the time to wait
     *
     * @throws ValidationException
     */
    public function __invoke(
        string $key,
        string $field,
        int $attempts = self::MAX_ATTEMPTS,
        int $seconds = self::DECAY_SECONDS,
        string $refusal = 'Too many attempts. Try again in',
    ): void {
        $key = $this->hash($key);

        if ($this->limiter->hit($key, $seconds) > $attempts) {
            throw ValidationException::withMessages([$field => "{$refusal} {$this->wait($this->limiter->availableIn($key))}."]);
        }
    }

    /**
     * Takes back the count of one attempt that was right, where the wrong ones before it still count.
     */
    public function takeBack(string $key, int $seconds): void
    {
        $this->limiter->decrement($this->hash($key), $seconds);
    }

    /**
     * Forgets the attempts, after one that was right.
     */
    public function clear(string $key): void
    {
        $this->limiter->clear($this->hash($key));
    }

    private function wait(int $seconds): string
    {
        return match (true) {
            $seconds <= 120 => "{$seconds} seconds",
            $seconds <= 7_200 => ceil($seconds / 60).' minutes',
            default => ceil($seconds / 3_600).' hours',
        };
    }

    /**
     * The longest address would not fit the cache table's key column.
     */
    private function hash(string $key): string
    {
        return 'attempts:'.hash('sha256', $key);
    }
}
