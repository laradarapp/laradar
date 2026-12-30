<?php

declare(strict_types=1);

use App\Actions\Auth\UpdateProfileAction;
use App\DTOs\Auth\UpdateProfileDto;
use App\Models\User;
use Illuminate\Validation\ValidationException;

it('says that the address is taken when another account got it after the form was checked', function (): void {
    $user = User::factory()->create(['name' => 'Maya', 'email' => 'maya@acme.example']);
    User::factory()->create(['email' => 'new@acme.example']);

    expect(fn () => app(UpdateProfileAction::class)($user, new UpdateProfileDto('Changed', 'new@acme.example')))
        // As the form itself says it.
        ->toThrow(fn (ValidationException $exception) => expect($exception->errors())
            ->toBe(['email' => ['The email has already been taken.']]))
        ->and($user->fresh()->only('name', 'email'))->toBe(['name' => 'Maya', 'email' => 'maya@acme.example']);
});
