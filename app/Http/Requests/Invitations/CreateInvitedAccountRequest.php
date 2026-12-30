<?php

declare(strict_types=1);

namespace App\Http\Requests\Invitations;

use App\DTOs\Auth\CreateInvitedUserDto;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

final class CreateInvitedAccountRequest extends FormRequest
{
    /**
     * @return array<string, list<string|Password>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ];
    }

    public function toDto(): CreateInvitedUserDto
    {
        return new CreateInvitedUserDto(name: $this->validated('name'), password: $this->validated('password'));
    }
}
