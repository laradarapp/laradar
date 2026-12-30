<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->text('two_factor_secret')->nullable();
            // The hashes of those that are not used yet.
            $table->json('two_factor_recovery_codes')->nullable();
            // Two-factor login is on once this is set, not once there is a secret.
            $table->timestamp('two_factor_confirmed_at')->nullable();
            // The 30-second step of the last code that was accepted, so that none is accepted twice.
            $table->bigInteger('two_factor_last_step')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn([
                'two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at', 'two_factor_last_step',
            ]);
        });
    }
};
