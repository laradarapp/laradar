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
        Schema::create('job_attempt_events', function (Blueprint $table): void {
            $table->id();
            $table->decimal('timestamp', 16, 6);
            $table->string('deploy')->nullable();
            $table->string('server');
            $table->string('_group');
            $table->uuid('trace_id');
            $table->string('user')->nullable();
            $table->uuid('job_id');
            $table->uuid('attempt_id');
            $table->integer('attempt');
            $table->string('name');
            $table->string('connection');
            $table->string('queue');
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
            $table->index('job_id');
            $table->index('attempt_id');
            $table->index('name');
            $table->index('connection');
            $table->index('queue');
            $table->index('status');
            $table->index('attempt');
            $table->index(['job_id', 'attempt']);
            $table->index(['queue', 'status']);
            $table->index(['status', 'timestamp']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('job_attempt_events');
    }
};
