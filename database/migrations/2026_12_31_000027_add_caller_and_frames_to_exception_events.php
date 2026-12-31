<?php

declare(strict_types=1);

use App\Services\ClickHouse\ClickHouse;
use Illuminate\Database\Migrations\Migration;

/**
 * What ran the exception's code, and its stack frames as a JSON list. Empty means that it is not recorded, as in every row stored
 * before. The frames are read for one exception at a time, never for a list.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(ClickHouse::class)->statement(<<<'SQL'
            ALTER TABLE exception_events
                ADD COLUMN IF NOT EXISTS execution_type LowCardinality(String) DEFAULT '',
                ADD COLUMN IF NOT EXISTS execution_name LowCardinality(String) DEFAULT '',
                ADD COLUMN IF NOT EXISTS frames String DEFAULT ''
            SQL);
    }
};
