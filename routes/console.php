<?php

declare(strict_types=1);

use App\Actions\TempFixes\FixQueryGroupings;
use App\Jobs\SyncEventGroupingsJob;

Artisan::command('fix:groupings', function (
    FixQueryGroupings $action,
) {
    $action->handle();
});

Schedule::job(new SyncEventGroupingsJob(), 'event-groupings')
    ->everyMinute();
