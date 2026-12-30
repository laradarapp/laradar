<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\DTOs\Auth\ResetPasswordDto;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

final class ResetPasswordRequest extends FormRequest
{
    public const string LINK_REFUSED = 'This link no longer works. Ask for a new one.';

    /**
     * @return array<string, list<string|Password>>
     */
    public function rules(): array
    {
        return [
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ];
    }

    /**
     * Both come from the link, so there is no field to correct.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['token' => self::LINK_REFUSED, 'email' => self::LINK_REFUSED];
    }

    public function toDto(): ResetPasswordDto
    {
        return new ResetPasswordDto(
            // Addresses are stored in lower case.
            email: Str::lower($this->validated('email')),
            token: $this->validated('token'),
            password: $this->validated('password'),
        );
    }
}
