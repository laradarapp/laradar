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
        Schema::create('request_events', function (Blueprint $table): void {
            $table->id();
            $table->string('identifier', 32)->index();
            $table->decimal('timestamp', 16, 6)->index();
            $table->string('deploy');
            $table->string('server');
            $table->string('_group');
            $table->uuid('trace_id')->index();
            $table->string('user');
            $table->string('method');
            $table->string('url');
            $table->string('route_name');
            $table->string('route_methods')->index();
            $table->string('route_domain');
            $table->string('route_path')->index();
            $table->string('route_action');
            $table->string('ip');
            $table->integer('duration');
            $table->integer('status_code')->index();
            $table->integer('request_size');
            $table->integer('response_size');
            $table->integer('bootstrap');
            $table->integer('before_middleware');
            $table->integer('action');
            $table->integer('render');
            $table->integer('after_middleware');
            $table->integer('sending');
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
            $table->integer('peak_memory_usage');
            $table->text('exception_preview');
            $table->foreignIdFor(Environment::class);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('request_events');
    }
};
