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
        Schema::create('command_events', function (Blueprint $table): void {
            $table->id();
            $table->decimal('timestamp', 16, 6);
            $table->string('identifier', 32)->index();
            $table->string('deploy')->nullable();
            $table->string('server');
            $table->string('_group');
            $table->uuid('trace_id');
            $table->string('class');
            $table->string('name');
            $table->text('command');
            $table->integer('exit_code');
            $table->integer('duration');
            $table->integer('bootstrap');
            $table->integer('action');
            $table->integer('terminating');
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
            $table->index('class');
            $table->index('name');
            $table->index('exit_code');
            $table->index(['name', 'exit_code']);
            $table->index(['exit_code', 'timestamp']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('command_events');
    }
};
