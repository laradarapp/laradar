<?php

declare(strict_types=1);

use App\Actions\Auth\CreateUserAction;
use App\DTOs\Auth\CreateUserDto;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Hash;

it('creates a user who owns a new team', function (): void {
    $this->freezeSecond();

    $user = app(CreateUserAction::class)(new CreateUserDto('Maya', 'maya@acme.example', 'Acme', 'a-long-password'));

    expect($user->name)->toBe('Maya')
        ->and($user->email)->toBe('maya@acme.example')
        ->and(Hash::check('a-long-password', $user->password))->toBeTrue()
        ->and($user->teams()->sole()->name)->toBe('Acme');

    $this->assertDatabaseHas('team_user', ['user_id' => $user->id, 'role' => 'owner', 'joined_at' => now()]);
});

it('creates no user when their team cannot be created', function (): void {
    $dto = new CreateUserDto('Maya', 'maya@acme.example', str_repeat('x', 256), 'a-long-password');

    expect(fn () => app(CreateUserAction::class)($dto))->toThrow(QueryException::class)
        ->and(User::count())->toBe(0);
});
