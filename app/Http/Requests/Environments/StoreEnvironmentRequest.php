<?php

declare(strict_types=1);

namespace App\Http\Requests\Environments;

use App\DTOs\Environments\CreateEnvironmentDto;
use Illuminate\Foundation\Http\FormRequest;

final class StoreEnvironmentRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'classification' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * The form labels these fields "Application" and "Environment".
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'application',
            'classification' => 'environment',
        ];
    }

    public function toDto(): CreateEnvironmentDto
    {
        return new CreateEnvironmentDto(
            name: $this->validated('name'),
            classification: $this->validated('classification'),
        );
    }
}
