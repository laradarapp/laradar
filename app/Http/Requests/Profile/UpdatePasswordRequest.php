<?php

declare(strict_types=1);

namespace App\Http\Requests\Profile;

use App\DTOs\Auth\ChangePasswordDto;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

final class UpdatePasswordRequest extends FormRequest
{
    /**
     * @return array<string, list<string|Password>>
     */
    public function rules(): array
    {
        return [
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['password' => 'new password'];
    }

    public function toDto(): ChangePasswordDto
    {
        return new ChangePasswordDto(password: $this->validated('password'));
    }
}
