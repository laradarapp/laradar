<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\Analytics\SyncEventGroupingsAction;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;

final class SyncEventGroupingsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public function __construct()
    {
        $this->onQueue('event-groupings');
    }

    public function handle(
        SyncEventGroupingsAction $syncAction,
    ): void {
        $syncAction->handle();
    }
}
