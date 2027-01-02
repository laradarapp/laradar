<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alert_settings', function (Blueprint $table): void {
            $table->foreignId('environment_id')->primary()->constrained()->cascadeOnDelete();
            $table->timestamp('evaluated_at')->nullable();
            // Exceptions first seen before this are known. Null until it can be said, and again after ClickHouse was restored empty.
            $table->timestamp('new_since')->nullable();
            $table->boolean('includes_messages')->default(false);
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alert_settings');
    }
};
