<?php

declare(strict_types=1);

namespace App\Actions\Alerts;

/**
 * Who hears about the health of the install itself.
 */
final readonly class FindOperatorAction
{
    /**
     * @return string|null the address, or null for nobody: also when what is set is not an address
     */
    public function __invoke(): ?string
    {
        $address = filter_var(trim((string) config('laradar.operator_email')), FILTER_VALIDATE_EMAIL);

        return $address === false ? null : $address;
    }

    /**
     * Whether something is set that nobody could be reached by.
     */
    public function isMistyped(): bool
    {
        return trim((string) config('laradar.operator_email')) !== '' && $this() === null;
    }
}
