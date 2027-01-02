<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * When laradar:notify last finished a round, complete or not, when a complete one, and when the install was last behind. One row.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alert_notifier', function (Blueprint $table): void {
            $table->unsignedSmallInteger('id')->primary();
            $table->timestamp('ran_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('behind_at')->nullable();
            $table->timestamp('created_at');
        });

        DB::table('alert_notifier')->insert(['id' => 1, 'created_at' => now()]);
    }

    public function down(): void
    {
        Schema::dropIfExists('alert_notifier');
    }
};
