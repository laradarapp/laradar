<?php

declare(strict_types=1);

use App\Actions\Environments\CreateEnvironmentAction;
use App\DTOs\Environments\CreateEnvironmentDto;
use App\Models\Team;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

it('creates an environment with a random identifier and an encrypted token', function (): void {
    $team = Team::factory()->create();

    $environment = app(CreateEnvironmentAction::class)($team, new CreateEnvironmentDto('Storefront', 'Production'));

    $stored = DB::table('environments')->sole();

    expect($stored->team_id)->toBe($team->id)
        ->and($stored->name)->toBe('Storefront')
        ->and($stored->classification)->toBe('Production')
        ->and(Str::isUuid($stored->uuid, 4))->toBeTrue()
        ->and($environment->token)->toMatch('/^ldr_[A-Za-z0-9]{48}$/')
        ->and($stored->token)->not->toContain($environment->token)
        ->and($environment->fresh()->token)->toBe($environment->token)
        ->and($stored->token_hash)->toBe(hash('sha256', $environment->token));
});
