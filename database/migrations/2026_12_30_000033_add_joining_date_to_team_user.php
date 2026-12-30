<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('team_user', function (Blueprint $table): void {
            // Unknown for the memberships from before this column.
            $table->timestamp('joined_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('team_user', function (Blueprint $table): void {
            $table->dropColumn('joined_at');
        });
    }
};
