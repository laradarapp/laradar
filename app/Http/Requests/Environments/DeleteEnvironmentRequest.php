<?php

declare(strict_types=1);

namespace App\Http\Requests\Environments;

use Illuminate\Foundation\Http\FormRequest;

final class DeleteEnvironmentRequest extends FormRequest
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
}
