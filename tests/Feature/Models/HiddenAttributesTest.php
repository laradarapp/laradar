<?php

declare(strict_types=1);

use App\Models\Environment;
use App\Models\TeamInvitation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

it('leaves the secrets out of what a model prints', function (Closure $create, array $secrets): void {
    $model = $create()->fresh();

    foreach ($secrets as $secret) {
        // Otherwise a misspelled name would pass.
        expect($model->getAttributes())->toHaveKey($secret);
    }

    expect(array_intersect(array_keys($model->toArray()), $secrets))->toBe([]);
})->with([
    'user' => [
        fn (): User => User::factory()->withTwoFactor('JBSWY3DPEHPK3PXP')->create(),
        ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes', 'two_factor_last_step'],
    ],
    'invitation' => [fn (): TeamInvitation => TeamInvitation::factory()->create(), ['token_hash', 'token']],
    'environment' => [fn (): Environment => Environment::factory()->create(), ['token_hash', 'token']],
]);

it('stores secrets that must be read again encrypted', function (): void {
    $user = User::factory()->withTwoFactor('JBSWY3DPEHPK3PXP')->create();
    $invitation = TeamInvitation::factory()->create();

    expect(DB::table('users')->where('id', $user->id)->value('two_factor_secret'))->not->toContain('JBSWY3DPEHPK3PXP')
        ->and($user->fresh()->two_factor_secret)->toBe('JBSWY3DPEHPK3PXP')
        ->and(DB::table('team_invitations')->value('token'))->not->toContain($invitation->token)
        ->and($invitation->fresh()->token)->toBe($invitation->token);
});
