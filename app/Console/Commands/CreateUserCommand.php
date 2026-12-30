<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Auth\ChangePasswordAction;
use App\Actions\Auth\CreateUserAction;
use App\Actions\Auth\TurnOffTwoFactorAction;
use App\DTOs\Auth\ChangePasswordDto;
use App\DTOs\Auth\CreateUserDto;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

#[Signature('laradar:user
    {--name= : The name of the user}
    {--email= : The email address they log in with}
    {--team= : The name of their team}
    {--password= : Their password. Leave it out to be asked, which keeps it out of your shell history}
    {--reset-password : Give an existing user a new password instead}
    {--disable-two-factor : Turn two-factor login off for an existing user instead}')]
#[Description('Create a user and a team they own, or let an existing user back in')]
final class CreateUserCommand extends Command
{
    public function handle(CreateUserAction $createUser): int
    {
        if ($this->option('reset-password') || $this->option('disable-two-factor')) {
            return $this->laravel->call($this->letBackIn(...));
        }

        $input = [
            'name' => $this->option('name') ?? $this->ask('Name'),
            'email' => Str::lower((string) ($this->option('email') ?? $this->ask('Email address'))),
            'team' => $this->option('team') ?? $this->ask('Team name'),
            'password' => $this->option('password') ?? $this->secret('Password'),
        ];

        $validator = Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users'],
            'team' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', Password::defaults()],
        ]);

        if ($validator->fails()) {
            return $this->refuse($validator);
        }

        $user = $createUser(new CreateUserDto(
            name: $input['name'],
            email: $input['email'],
            teamName: $input['team'],
            password: $input['password'],
        ));

        $this->info("Created {$user->email}, owner of {$input['team']}.");

        return self::SUCCESS;
    }

    /**
     * For somebody who has lost their password or their phone, on an install without mail. It creates nothing.
     */
    private function letBackIn(ChangePasswordAction $changePassword, TurnOffTwoFactorAction $turnOffTwoFactor): int
    {
        $email = Str::lower((string) ($this->option('email') ?? $this->ask('Email address')));
        $user = User::query()->firstWhere('email', $email);

        if ($user === null) {
            $this->error("Nobody logs in with {$email}.");

            return self::FAILURE;
        }

        if ($this->option('reset-password')) {
            $input = ['password' => $this->option('password') ?? $this->secret('New password')];
            $validator = Validator::make($input, ['password' => ['required', 'string', Password::defaults()]]);

            if ($validator->fails()) {
                return $this->refuse($validator);
            }

            $changePassword($user, new ChangePasswordDto($input['password']));
            $this->info("{$user->email} has a new password, and is logged out everywhere.");
        }

        if ($this->option('disable-two-factor')) {
            $turnOffTwoFactor($user);
            $this->info("Two-factor login is off for {$user->email}.");
        }

        return self::SUCCESS;
    }

    private function refuse(ValidatorContract $validator): int
    {
        foreach ($validator->errors()->all() as $message) {
            $this->error($message);
        }

        return self::FAILURE;
    }
}
