<?php

declare(strict_types=1);

use App\Services\ClickHouse\ClickHouse;
use Illuminate\Database\Migrations\Migration;

/**
 * Fourteen views write to the summary, so one drain batch can add fourteen blocks a day to it. It remembers 1,000 for each
 * view, or it would forget an insert before the event tables do, and count a late replay twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(ClickHouse::class)->statement(<<<'SQL'
            ALTER TABLE event_rollups MODIFY SETTING non_replicated_deduplication_window = 14000
            SQL);
    }
};
