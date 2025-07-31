<?php

declare(strict_types=1);

namespace App\Concerns;

trait Arrayable
{
    public function toArray(): array
    {
        return get_object_vars($this);
    }
}
