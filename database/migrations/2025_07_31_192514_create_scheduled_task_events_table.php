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
        Schema::create('scheduled_task_events', function (Blueprint $table): void {
            $table->id();
            $table->decimal('timestamp', 16, 6);
            $table->string('identifier', 32)->index();
            $table->string('deploy')->nullable();
            $table->string('server');
            $table->string('_group');
            $table->uuid('trace_id');
            $table->string('name');
            $table->string('cron');
            $table->string('timezone');
            $table->boolean('without_overlapping');
            $table->boolean('on_one_server');
            $table->boolean('run_in_background');
            $table->boolean('even_in_maintenance_mode');
            $table->string('status');
            $table->integer('duration');
            $table->integer('exceptions');
            $table->integer('logs');
            $table->integer('queries');
            $table->integer('lazy_loads');
            $table->integer('jobs_queued');
            $table->integer('mail');
            $table->integer('notifications');
            $table->integer('outgoing_requests');
            $table->integer('files_read');
            $table->integer('files_written');
            $table->integer('cache_events');
            $table->integer('hydrated_models');
            $table->bigInteger('peak_memory_usage');
            $table->text('exception_preview')->nullable();
            $table->foreignIdFor(Environment::class);
            $table->timestamps();

            // Indexes
            $table->index('trace_id');
            $table->index('timestamp');
            $table->index('_group');
            $table->index('name');
            $table->index('cron');
            $table->index('status');
            $table->index(['name', 'status']);
            $table->index(['status', 'timestamp']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('scheduled_task_events');
    }
};
