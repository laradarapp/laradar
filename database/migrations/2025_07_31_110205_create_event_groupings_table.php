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
        Schema::create('event_groupings', function (Blueprint $table): void {
            $table->string('identifier')->primary();
            $table->foreignIdFor(Environment::class);
            $table->string('type')->index();
            $table->string('value_1');
            $table->string('value_2')->nullable();
            $table->string('value_3')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('event_groupings');
    }
};
