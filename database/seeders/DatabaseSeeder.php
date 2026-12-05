<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $demoPassword = trim((string) env('DEMO_USER_PASSWORD', ''));

        if ($demoPassword === '') {
            return;
        }

        User::updateOrCreate(
            ['email' => 'demo@example.com'],
            [
                'name' => 'Demo Business Owner',
                'password' => Hash::make($demoPassword),
            ]
        );
    }
}
