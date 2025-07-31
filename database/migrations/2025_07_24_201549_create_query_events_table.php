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
        Schema::create('query_events', function (Blueprint $table): void {
            $table->id();
            $table->string('identifier', 32)->index();
            $table->decimal('timestamp', 16, 6);
            $table->string('deploy')->nullable();
            $table->string('server');
            $table->string('_group');
            $table->uuid('trace_id');
            $table->string('execution_source');
            $table->uuid('execution_id');
            $table->text('execution_preview');
            $table->string('execution_stage');
            $table->string('user')->nullable();
            $table->text('sql');
            $table->string('file')->nullable();
            $table->integer('line')->default(0);
            $table->integer('duration');
            $table->string('connection');
            $table->foreignIdFor(Environment::class);
            $table->timestamps();

            // Indexes
            $table->index('trace_id');
            $table->index('sql_md5');
            $table->index('execution_id');
            $table->index('timestamp');
            $table->index('connection');
            $table->index('duration');
            $table->index('execution_stage');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('query_events');
    }
};
