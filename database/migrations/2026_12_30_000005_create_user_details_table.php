<?php

declare(strict_types=1);

use App\Services\ClickHouse\ClickHouse;
use Illuminate\Database\Migrations\Migration;

/**
 * The latest name of each user. Every request of a signed-in user adds a row, and ClickHouse keeps the newest of each
 * when it merges parts, so read it with FINAL. It is not partitioned, because rows of one user in two partitions would
 * never merge.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(ClickHouse::class)->statement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS user_details
            (
                environment_uuid UUID,
                user_id String,
                name String,
                username String,
                timestamp DateTime64(6, 'UTC')
            )
            ENGINE = ReplacingMergeTree(timestamp)
            ORDER BY (environment_uuid, user_id)
            SETTINGS non_replicated_deduplication_window = 1000,
                     fsync_after_insert = 1, fsync_part_directory = 1
            SQL);
    }
};
