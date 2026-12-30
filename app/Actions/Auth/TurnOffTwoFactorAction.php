<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class TurnOffTwoFactorAction
{
    /**
     * Eloquent would first decrypt the secret to compare it, which fails when APP_KEY is lost, and that is when this is
     * needed most.
     */
    public function __invoke(User $user): void
    {
        DB::table('users')->where('id', $user->id)->update([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_last_step' => null,
            'updated_at' => now(),
        ]);
    }
}
