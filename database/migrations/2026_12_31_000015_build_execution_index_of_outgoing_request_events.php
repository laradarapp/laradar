<?php

declare(strict_types=1);

use App\Services\ClickHouse\ClickHouse;
use Illuminate\Database\Migrations\Migration;

/**
 * For the parts that were there before the index. ClickHouse returns at once and builds it in the background. Until then
 * reads give the same answers, and are only slower.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(ClickHouse::class)->statement(<<<'SQL'
            ALTER TABLE outgoing_request_events MATERIALIZE INDEX IF EXISTS execution_id
            SQL);
    }
};
