<?php

declare(strict_types=1);

use App\Services\ClickHouse\ClickHouse;
use Illuminate\Database\Migrations\Migration;

/**
 * A change of retention then only recalculates when each part expires, instead of rewriting the parts.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(ClickHouse::class)->statement(<<<'SQL'
            ALTER TABLE request_events MODIFY SETTING materialize_ttl_recalculate_only = 1
            SQL);
    }
};
