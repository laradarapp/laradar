<?php

declare(strict_types=1);

use App\Services\ClickHouse\ClickHouse;
use Illuminate\Database\Migrations\Migration;

/**
 * The server that it ran on. Empty means that it is not recorded, as in every row stored before.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(ClickHouse::class)->statement(<<<'SQL'
            ALTER TABLE scheduled_task_events
                ADD COLUMN IF NOT EXISTS server LowCardinality(String) DEFAULT ''
            SQL);
    }
};
