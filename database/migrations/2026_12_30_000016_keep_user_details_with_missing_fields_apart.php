<?php

declare(strict_types=1);

use App\Services\ClickHouse\ClickHouse;
use Illuminate\Database\Migrations\Migration;

/**
 * The beacon cannot always read the name and username of a user, and sends an empty one instead. ClickHouse keeps only
 * the newest row of each sorting key, so a row without a name would erase the name. With what is missing in the key,
 * a row only ever replaces one that knew the same fields: at most four rows for each user, of which a query takes
 * the latest name and username that are not empty.
 */
return new class extends Migration
{
    public function up(): void
    {
        // A sorting key can only be extended by a column that is added in the same statement and has no default.
        app(ClickHouse::class)->statement(<<<'SQL'
            ALTER TABLE user_details
                ADD COLUMN IF NOT EXISTS missing UInt8,
                MODIFY ORDER BY (environment_uuid, user_id, missing)
            SQL);
    }
};
