<?php

declare(strict_types=1);

namespace App\DTOs\Alerts;

final readonly class UpdateAlertRulesDto
{
    /**
     * @param  array<string, array{is_on: bool, threshold: int}>  $rules  by the value of the trigger, for all that an environment has
     */
    public function __construct(
        public array $rules,
        public bool $includesMessages,
    ) {}
}
