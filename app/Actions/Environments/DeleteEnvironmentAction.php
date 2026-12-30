<?php

declare(strict_types=1);

namespace App\Actions\Environments;

use App\Models\Environment;

final readonly class DeleteEnvironmentAction
{
    public function __construct(private DeleteEventsAction $deleteEvents) {}

    /**
     * PostgreSQL first. That puts the events out of reach and refuses the token, whatever ClickHouse does.
     */
    public function __invoke(Environment $environment): void
    {
        $environment->delete();

        ($this->deleteEvents)([$environment->uuid]);
    }
}
