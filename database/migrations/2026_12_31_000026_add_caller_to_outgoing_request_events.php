<?php

declare(strict_types=1);

use App\Services\ClickHouse\ClickHouse;
use Illuminate\Database\Migrations\Migration;

/**
 * What ran the event, as the log lines already say. Empty means that it is not recorded, as in every row stored before.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(ClickHouse::class)->statement(<<<'SQL'
            ALTER TABLE outgoing_request_events
                ADD COLUMN IF NOT EXISTS execution_type LowCardinality(String) DEFAULT '',
                ADD COLUMN IF NOT EXISTS execution_name LowCardinality(String) DEFAULT ''
            SQL);
    }
};
