<?php

declare(strict_types=1);

namespace App\Http\Requests\Teams;

use App\DTOs\Teams\ChangeRoleDto;
use App\Enums\TeamRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

final class ChangeRoleRequest extends FormRequest
{
    /**
     * @return array<string, list<string|Enum>>
     */
    public function rules(): array
    {
        return [
            'role' => ['required', Rule::enum(TeamRole::class)],
        ];
    }

    public function toDto(): ChangeRoleDto
    {
        return new ChangeRoleDto(role: TeamRole::from($this->validated('role')));
    }
}
