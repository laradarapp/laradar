<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('environments', function (Blueprint $table): void {
            $table->id();
            // Random, and the tenant key of every ClickHouse row. The sequence above restarts if this
            // database is recreated, and must never be used there.
            $table->uuid()->unique();
            $table->foreignId('team_id')->index()->constrained();
            $table->string('name');
            $table->string('classification');
            $table->string('token_hash', 64)->unique();
            $table->text('token');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('environments');
    }
};
