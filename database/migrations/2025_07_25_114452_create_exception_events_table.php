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
        Schema::create('exception_events', function (Blueprint $table): void {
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
            $table->string('class');
            $table->text('file');
            $table->integer('line');
            $table->text('message');
            $table->string('code');
            $table->longText('trace');
            $table->boolean('handled');
            $table->string('php_version');
            $table->string('laravel_version');
            $table->foreignIdFor(Environment::class);
            $table->timestamps();

            // Indexes
            $table->index('trace_id');
            $table->index('execution_id');
            $table->index('timestamp');
            $table->index('_group');
            $table->index('class');
            $table->index('handled');
            $table->index(['class', 'timestamp']);
            $table->index(['handled', 'timestamp']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exception_events');
    }
};
