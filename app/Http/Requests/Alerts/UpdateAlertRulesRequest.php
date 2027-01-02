<?php

declare(strict_types=1);

namespace App\Http\Requests\Alerts;

use App\DTOs\Alerts\UpdateAlertRulesDto;
use App\Enums\AlertTrigger;
use Illuminate\Foundation\Http\FormRequest;

final class UpdateAlertRulesRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        $rules = [
            // Anything that is not a trigger of an environment is refused.
            'rules' => ['required', 'array:'.implode(',', array_column(AlertTrigger::ofEnvironments(), 'value'))],
            'includes_messages' => ['required', 'boolean'],
        ];

        foreach (AlertTrigger::ofEnvironments() as $trigger) {
            $rules["rules.{$trigger->value}.is_on"] = ['required', 'boolean'];
            $rules["rules.{$trigger->value}.threshold"] = ['required', 'integer', 'between:1,'.$trigger->highestThreshold()];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['rules.*.is_on' => 'switch', 'rules.*.threshold' => 'number'];
    }

    public function toDto(): UpdateAlertRulesDto
    {
        return new UpdateAlertRulesDto(
            rules: array_map(
                fn (array $rule): array => ['is_on' => (bool) $rule['is_on'], 'threshold' => (int) $rule['threshold']],
                $this->validated('rules'),
            ),
            includesMessages: $this->boolean('includes_messages'),
        );
    }
}
