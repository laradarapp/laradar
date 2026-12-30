<?php

declare(strict_types=1);

/*
 * Fails unless Laradar, with the settings this process was given, would use the named database on both servers.
 * Run it before anything is written: a DB_URL, for example, wins over DB_DATABASE.
 *
 *   php target.php <name>
 */

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
(require __DIR__.'/../../bootstrap/app.php')->make(Kernel::class)->bootstrap();

foreach (['PostgreSQL' => DB::connection()->getDatabaseName(), 'ClickHouse' => config('laradar.clickhouse.database')] as $server => $name) {
    if ($name !== $argv[1] || preg_match('/^laradar_(e2e|load)_/', $name) !== 1) {
        fwrite(STDERR, "Refusing the {$server} database \"{$name}\" instead of \"{$argv[1]}\".\n");
        exit(1);
    }
}
