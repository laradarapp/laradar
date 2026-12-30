<?php

declare(strict_types=1);

namespace App\Actions\Environments;

use App\Models\Environment;
use App\Models\User;
use Illuminate\Contracts\Encryption\StringEncrypter;
use Illuminate\Support\Facades\DB;

final readonly class RotateTokenAction
{
    public function __construct(
        private GenerateTokenAction $generateToken,
        private StringEncrypter $encrypter,
    ) {}

    /**
     * The old token stops working at once. Eloquent would first decrypt the old copy to compare it, which fails
     * when APP_KEY is lost, and that is when a new token is needed most.
     */
    public function __invoke(Environment $environment, User $user): void
    {
        $token = ($this->generateToken)();
        $now = now();

        DB::table('environments')->where('id', $environment->id)->update([
            'token_hash' => hash('sha256', $token),
            'token' => $this->encrypter->encryptString($token),
            'token_rotated_at' => $now,
            'token_rotated_by' => $user->id,
            'updated_at' => $now,
        ]);
    }
}
