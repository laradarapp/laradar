<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Analytics\SyncEventGroupingsAction;
use App\Models\EventGrouping;
use App\Models\ExceptionEvent;
use Illuminate\Console\Command;

final class FixExceptions extends Command
{
    protected $signature = 'laradar:fix-exceptions';

    protected $description = 'Fixes the exceptions table';

    public function handle(): void {

        $events = ExceptionEvent::all();
        foreach ($events as $event) {
            $event->update([
                'identifier' => $this->generateIdentifier($event),
            ]);
        }
    }

    private function generateIdentifier(ExceptionEvent $event): string
    {
        return md5(
            $event->class . '|' . $event->message . '|' . $event->file . ':' . $event->line
        );
    }
}
