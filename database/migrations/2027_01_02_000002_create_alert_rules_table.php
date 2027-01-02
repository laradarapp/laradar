<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What counts as a problem in an environment. A trigger without a row has its defaults.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alert_rules', function (Blueprint $table): void {
            $table->foreignId('environment_id')->constrained()->cascadeOnDelete();
            $table->string('trigger', 32);
            $table->boolean('is_on');
            $table->unsignedInteger('threshold');
            $table->timestamp('watched_since');
            $table->timestamp('changed_at')->nullable();

            $table->primary(['environment_id', 'trigger']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alert_rules');
    }
};
