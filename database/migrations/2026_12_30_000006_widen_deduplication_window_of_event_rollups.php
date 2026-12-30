<?php

declare(strict_types=1);

use App\Services\ClickHouse\ClickHouse;
use Illuminate\Database\Migrations\Migration;

/**
 * The views of several tables write to the summary, up to eight blocks a day for one drain batch. With the window of
 * the event tables it would forget an insert long before they do, and count a late replay twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(ClickHouse::class)->statement(<<<'SQL'
            ALTER TABLE event_rollups MODIFY SETTING non_replicated_deduplication_window = 8000
            SQL);
    }
};
