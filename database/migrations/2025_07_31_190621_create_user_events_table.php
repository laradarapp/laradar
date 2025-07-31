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
        Schema::create('user_events', function (Blueprint $table): void {
            $table->id();
            $table->decimal('timestamp', 16, 6);
            $table->string('identifier', 32)->index();
            $table->string('user_id');
            $table->string('name');
            $table->string('username');
            $table->foreignIdFor(Environment::class);
            $table->timestamps();

            // Indexes
            $table->index('timestamp');
            $table->index('user_id');
            $table->index('username');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('user_events');
    }
};
