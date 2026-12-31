<?php

declare(strict_types=1);

use App\Services\ClickHouse\ClickHouse;
use Illuminate\Database\Migrations\Migration;

/**
 * What ran the attempt, its number and its server. Empty, or 0 for the number, means that it is not recorded, as in every row
 * stored before.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(ClickHouse::class)->statement(<<<'SQL'
            ALTER TABLE job_attempt_events
                ADD COLUMN IF NOT EXISTS execution_type LowCardinality(String) DEFAULT '',
                ADD COLUMN IF NOT EXISTS execution_name LowCardinality(String) DEFAULT '',
                ADD COLUMN IF NOT EXISTS attempt UInt32 DEFAULT 0,
                ADD COLUMN IF NOT EXISTS server LowCardinality(String) DEFAULT ''
            SQL);
    }
};
