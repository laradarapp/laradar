<?php

declare(strict_types=1);

namespace App\Http\Requests\Teams;

use App\DTOs\Teams\CreateTeamDto;
use Illuminate\Foundation\Http\FormRequest;

final class StoreTeamRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['name' => 'team name'];
    }

    public function toDto(): CreateTeamDto
    {
        return new CreateTeamDto(name: $this->validated('name'));
    }
}
