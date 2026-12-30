<?php

declare(strict_types=1);

namespace App\Http\Requests\Invitations;

use App\DTOs\Auth\LoginDto;
use Illuminate\Foundation\Http\FormRequest;

final class LogInToInvitationRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'password' => ['required', 'string'],
        ];
    }

    /**
     * @param  string  $email  the invited address, never one from the form
     */
    public function toDto(string $email): LoginDto
    {
        return new LoginDto(email: $email, password: $this->validated('password'), ipAddress: (string) $this->ip());
    }
}
