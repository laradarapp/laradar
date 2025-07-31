<?php

declare(strict_types=1);

namespace App\Concerns;

trait HasIdentifier
{
    public function getIdentifier(): ?string
    {
        return null;
    }

    public function getValues(): ?array
    {
        return null;
    }
}
