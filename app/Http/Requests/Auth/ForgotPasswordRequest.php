<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\DTOs\Auth\SendResetLinkDto;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

final class ForgotPasswordRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255'],
        ];
    }

    public function toDto(): SendResetLinkDto
    {
        // Addresses are stored in lower case.
        return new SendResetLinkDto(email: Str::lower($this->validated('email')));
    }
}
