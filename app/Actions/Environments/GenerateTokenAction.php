<?php

declare(strict_types=1);

namespace App\Actions\Environments;

use Illuminate\Support\Str;

final class GenerateTokenAction
{
    public function __invoke(): string
    {
        return 'ldr_'.Str::random(48);
    }
}
