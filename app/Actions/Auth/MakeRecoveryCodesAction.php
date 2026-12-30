<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Models\User;

/**
 * Replaces the recovery codes of a user. Only their hashes are stored, so this is the one time they can be shown.
 */
final readonly class MakeRecoveryCodesAction
{
    public const int NUMBER = 8;

    private const int GROUPS = 4;

    private const int GROUP_CHARACTERS = 4;

    /** Without digits that look like a letter. */
    private const string CHARACTERS = 'abcdefghijklmnopqrstuvwxyz234567';

    public function __construct(private HashRecoveryCodeAction $hashRecoveryCode) {}

    /**
     * @return list<string> such as "k3vd-x2mq-7hna-pw5c"
     */
    public function __invoke(User $user): array
    {
        $codes = array_map($this->code(...), range(1, self::NUMBER));

        $user->forceFill(['two_factor_recovery_codes' => array_map($this->hashRecoveryCode, $codes)])->save();

        return $codes;
    }

    private function code(): string
    {
        $characters = '';

        for ($number = 0; $number < self::GROUPS * self::GROUP_CHARACTERS; $number++) {
            $characters .= self::CHARACTERS[random_int(0, strlen(self::CHARACTERS) - 1)];
        }

        return implode('-', str_split($characters, self::GROUP_CHARACTERS));
    }
}
