<?php

declare(strict_types=1);

namespace App\Http\Requests\Profile;

use App\DTOs\Auth\UpdateProfileDto;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\RequiredIf;
use Illuminate\Validation\Rules\Unique;

final class UpdateProfileRequest extends FormRequest
{
    /**
     * @return array<string, list<string|RequiredIf|Unique>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users')->ignore($this->user())],
            'password' => [Rule::requiredIf($this->changesEmail()), 'nullable', 'string'],
        ];
    }

    /**
     * An open session must not be enough to send the password reset somewhere else.
     */
    public function changesEmail(): bool
    {
        return $this->input('email') !== $this->user()->email;
    }

    public function toDto(): UpdateProfileDto
    {
        return new UpdateProfileDto(name: $this->validated('name'), email: $this->validated('email'));
    }

    protected function prepareForValidation(): void
    {
        // Addresses are stored in lower case.
        if (is_string($this->input('email'))) {
            $this->merge(['email' => Str::lower($this->input('email'))]);
        }
    }
}
