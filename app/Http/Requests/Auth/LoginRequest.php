<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\DTOs\Auth\LoginDto;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

final class LoginRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string'],
        ];
    }

    public function toDto(): LoginDto
    {
        return new LoginDto(
            // Addresses are stored in lower case.
            email: Str::lower($this->validated('email')),
            password: $this->validated('password'),
            ipAddress: (string) $this->ip(),
        );
    }
}
