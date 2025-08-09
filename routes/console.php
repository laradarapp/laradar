<?php

declare(strict_types=1);

use App\Jobs\SyncEventGroupingsJob;

Schedule::job(new SyncEventGroupingsJob(), 'event-groupings')
    ->everyMinute();
