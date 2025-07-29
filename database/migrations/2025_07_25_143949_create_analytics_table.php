<?php

declare(strict_types=1);

use App\Models\Environment;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('analytics', function (Blueprint $table): void {
            $table->id();
            $table->string('type')->index();
            $table->foreignIdFor(Environment::class);
            $table->string('timeframe')->index();
            $table->dateTime('start_from')->index();
            $table->integer('total_count')->nullable();
            $table->integer('min_duration')->nullable();
            $table->integer('max_duration')->nullable();
            $table->integer('avg_duration')->nullable();
            $table->string('group1_name')->nullable();
            $table->integer('group1_count')->nullable();
            $table->string('group2_name')->nullable();
            $table->integer('group2_count')->nullable();
            $table->string('group3_name')->nullable();
            $table->integer('group3_count')->nullable();
            $table->string('group4_name')->nullable();
            $table->integer('group4_count')->nullable();
            $table->timestamps();

            $table->index(['type', 'timeframe', 'start_from']);
            $table->index(['type', 'timeframe']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('analytics');
    }
};
