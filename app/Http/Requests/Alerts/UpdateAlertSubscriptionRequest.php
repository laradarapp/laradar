<?php

declare(strict_types=1);

namespace App\Http\Requests\Alerts;

use Illuminate\Foundation\Http\FormRequest;

final class UpdateAlertSubscriptionRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['is_on' => ['required', 'boolean']];
    }

    public function isOn(): bool
    {
        return $this->boolean('is_on');
    }
}
