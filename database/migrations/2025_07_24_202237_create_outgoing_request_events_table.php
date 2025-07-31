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
        Schema::create('outgoing_request_events', function (Blueprint $table): void {
            $table->id();
            $table->decimal('timestamp', 16, 6);
            $table->string('identifier', 32)->index();
            $table->string('deploy')->nullable();
            $table->string('server');
            $table->string('_group');
            $table->uuid('trace_id');
            $table->string('execution_source');
            $table->uuid('execution_id');
            $table->text('execution_preview');
            $table->string('execution_stage');
            $table->string('user')->nullable();
            $table->string('host');
            $table->string('method', 10);
            $table->text('url');
            $table->integer('duration');
            $table->integer('request_size');
            $table->integer('response_size');
            $table->integer('status_code');
            $table->foreignIdFor(Environment::class);
            $table->timestamps();

            // Indexes
            $table->index('trace_id');
            $table->index('execution_id');
            $table->index('timestamp');
            $table->index('status_code');
            $table->index('method');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('outgoing_request_events');
    }
};
