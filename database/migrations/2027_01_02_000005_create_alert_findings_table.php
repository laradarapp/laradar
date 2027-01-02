<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What the triggers found. It is suspected after the first round that sees it, and confirmed after the next.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alert_findings', function (Blueprint $table): void {
            $table->id();
            // Null for what is about the install itself.
            $table->foreignId('environment_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('trigger', 32);
            $table->string('subject', 32);
            $table->timestamp('hour');
            $table->timestamp('covers_until');
            $table->jsonb('data');
            $table->timestamp('suspected_at');
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamp('settled_at')->nullable();
            $table->foreignId('message_id')->nullable()->index()->constrained('alert_messages')->nullOnDelete();

            // What keeps a finding from being written and told twice. Needs PostgreSQL 15 for the findings of the install.
            $table->unique(['environment_id', 'trigger', 'subject', 'hour'])->nullsNotDistinct();
            $table->index(['environment_id', 'confirmed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alert_findings');
    }
};
