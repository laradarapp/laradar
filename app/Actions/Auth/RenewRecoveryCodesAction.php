<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class RenewRecoveryCodesAction
{
    public function __construct(private MakeRecoveryCodesAction $makeRecoveryCodes) {}

    /**
     * @return list<string> the new codes. The old ones no longer work
     *
     * @throws ValidationException if two-factor login is off
     */
    public function __invoke(User $user): array
    {
        return DB::transaction(function () use ($user): array {
            // A login that uses an old code at the same moment would otherwise store the old ones again.
            $user = User::query()->lockForUpdate()->findOrFail($user->id);

            if ($user->two_factor_confirmed_at === null) {
                throw ValidationException::withMessages(['password' => 'Two-factor login is off.']);
            }

            return ($this->makeRecoveryCodes)($user);
        });
    }
}
