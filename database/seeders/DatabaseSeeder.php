<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Environment;
use App\Models\User;
use Illuminate\Database\Seeder;

final class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        User::factory()->create([
            'name' => 'Test User',
            'role' => 'admin',
            'email' => 'test@test.com',
        ]);

        //        Environment::factory()->create([
        //            'name' => 'Test Environment',
        //            'base_url' => 'https://second.test',
        //            'classification' => 'development',
        //            'token' => '1I8bVDMmuMe9DKT9hxRmCym3hQ3OQpoJ',
        //        ]);
    }
}
