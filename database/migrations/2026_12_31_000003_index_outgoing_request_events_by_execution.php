<?php

declare(strict_types=1);

use App\Services\ClickHouse\ClickHouse;
use Illuminate\Database\Migrations\Migration;

/**
 * The table is sorted by group, so the rows of one execution lie all over it. This lets a read by execution_id skip nearly
 * all of what does not hold them. It covers new parts only; those that exist get it from a migration of their own.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(ClickHouse::class)->statement(<<<'SQL'
            ALTER TABLE outgoing_request_events ADD INDEX IF NOT EXISTS execution_id execution_id TYPE bloom_filter(0.001) GRANULARITY 1
            SQL);
    }
};
