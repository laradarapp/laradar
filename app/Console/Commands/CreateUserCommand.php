<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Auth\CreateUserAction;
use App\DTOs\Auth\CreateUserDto;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

#[Signature('laradar:user
    {--name= : The name of the user}
    {--email= : The email address they log in with}
    {--team= : The name of their team}
    {--password= : Their password. Leave it out to be asked, which keeps it out of your shell history}')]
#[Description('Create a user and a team they own')]
final class CreateUserCommand extends Command
{
    public function handle(CreateUserAction $createUser): int
    {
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
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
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
}
