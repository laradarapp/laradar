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
        Schema::create('mail_events', function (Blueprint $table): void {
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
            $table->string('mailer');
            $table->string('class');
            $table->string('subject');
            $table->integer('to');
            $table->integer('cc');
            $table->integer('bcc');
            $table->integer('attachments');
            $table->integer('duration');
            $table->boolean('failed');
            $table->foreignIdFor(Environment::class);
            $table->timestamps();

            // Indexes
            $table->index('trace_id');
            $table->index('execution_id');
            $table->index('timestamp');
            $table->index('_group');
            $table->index('mailer');
            $table->index('class');
            $table->index('subject');
            $table->index('failed');
            $table->index(['mailer', 'class']);
            $table->index(['failed', 'timestamp']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('mail_events');
    }
};
