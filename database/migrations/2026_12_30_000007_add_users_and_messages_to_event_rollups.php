<?php

declare(strict_types=1);

use App\Services\ClickHouse\ClickHouse;
use Illuminate\Database\Migrations\Migration;

/**
 * Rows summarised before this count no users. The latest message has a column of its own, because the labels keep any
 * value of their group, not the newest.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(ClickHouse::class)->statement(<<<'SQL'
            ALTER TABLE event_rollups
                ADD COLUMN IF NOT EXISTS unique_users AggregateFunction(uniq, String),
                ADD COLUMN IF NOT EXISTS latest_message SimpleAggregateFunction(max, Tuple(DateTime64(6, 'UTC'), String))
            SQL);
    }
};
