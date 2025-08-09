<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Analytics\SyncEventGroupingsAction;
use App\Models\EventGrouping;
use Illuminate\Console\Command;

final class ResyncEventGroupings extends Command
{
    protected $signature = 'laradar:sync-event-groupings';

    protected $description = 'Syncs event groupings from newly created events.  Scheduled to run every minute.';

    public function handle(
        SyncEventGroupingsAction $syncEventGroupingsAction,
    ): void {
        EventGrouping::truncate();
        $syncEventGroupingsAction->handle();
    }
}
