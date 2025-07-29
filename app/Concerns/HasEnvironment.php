<?php

declare(strict_types=1);

namespace App\Concerns;

use App\Models\Environment;

trait HasEnvironment
{
    private ?Environment $environment = null;

    protected function getEnvironment(): Environment
    {
        if ($this->environment === null) {
            $this->environment = app('current.environment');
            if (! $this->environment === null) {
                abort(404);
            }
        }

        return $this->environment;
    }
}
