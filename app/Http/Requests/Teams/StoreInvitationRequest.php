<?php

declare(strict_types=1);

namespace App\Http\Requests\Teams;

use App\DTOs\Teams\InviteMemberDto;
use App\Enums\TeamRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

final class StoreInvitationRequest extends FormRequest
{
    /**
     * @return array<string, list<string|Enum>>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255'],
            'role' => ['required', Rule::enum(TeamRole::class)],
        ];
    }

    public function toDto(): InviteMemberDto
    {
        return new InviteMemberDto(
            // Addresses are stored in lower case.
            email: Str::lower($this->validated('email')),
            role: TeamRole::from($this->validated('role')),
        );
    }
}
