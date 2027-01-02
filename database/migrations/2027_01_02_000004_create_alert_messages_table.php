<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What is told at one time about one environment. Its findings name it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alert_messages', function (Blueprint $table): void {
            $table->id();
            // Null for what is about the install itself.
            $table->foreignId('environment_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamp('created_at');

            $table->index(['environment_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alert_messages');
    }
};
