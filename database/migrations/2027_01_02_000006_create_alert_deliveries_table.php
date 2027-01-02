<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One message to one person. Waits here until it is sent or given up.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alert_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('message_id')->constrained('alert_messages')->cascadeOnDelete();
            $table->string('channel', 16);
            // Null for the operator of the install, whose address is in the configuration.
            $table->foreignId('user_id')->nullable()->index()->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('attempts')->default(0);
            // Attempts after which the message may have arrived all the same.
            $table->unsignedSmallInteger('uncertain')->default(0);
            $table->timestamp('next_attempt_at')->index();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('failed_at')->nullable();

            $table->unique(['message_id', 'channel', 'user_id'])->nullsNotDistinct();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alert_deliveries');
    }
};
