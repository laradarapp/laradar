<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\DTOs\Auth\TwoFactorDto;
use Illuminate\Foundation\Http\FormRequest;

final class TwoFactorRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'code' => ['required_without:recovery_code', 'nullable', 'string', 'max:20'],
            'recovery_code' => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['code.required_without' => 'Enter the code from your authenticator app.'];
    }

    public function toDto(): TwoFactorDto
    {
        $recoveryCode = $this->validated('recovery_code');

        return $recoveryCode === null
            ? new TwoFactorDto(code: (string) preg_replace('/\s+/', '', $this->validated('code')), isRecoveryCode: false)
            : new TwoFactorDto(code: $recoveryCode, isRecoveryCode: true);
    }
}
