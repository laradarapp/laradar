<?php

declare(strict_types=1);

use App\Models\Environment;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('log_events', function (Blueprint $table): void {
            $table->id();
            $table->decimal('timestamp', 16, 6);
            $table->string('deploy')->nullable();
            $table->string('server');
            $table->uuid('trace_id');
            $table->string('execution_source');
            $table->uuid('execution_id');
            $table->text('execution_preview');
            $table->string('execution_stage');
            $table->string('user')->nullable();
            $table->string('level');
            $table->text('message');
            $table->text('context');
            $table->text('extra');
            $table->foreignIdFor(Environment::class);
            $table->timestamps();

            // Indexes
            $table->index('trace_id');
            $table->index('execution_id');
            $table->index('timestamp');
            $table->index('level');
            $table->index('execution_stage');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('log_events');
    }
};
