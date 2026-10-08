<?php

namespace Database\Seeders;

use App\Models\User;
use App\Support\IdGenerator;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        foreach (config('test_login.users', []) as $testUser) {
            User::query()->updateOrCreate(
                [
                    'user_id' => $testUser['user_id'] ?? IdGenerator::generate(),
                ],
                [
                    'display_name' => $testUser['display_name'],
                    'avatar_url' => null,
                ],
            )->oauthAccounts()->updateOrCreate(
                ['provider' => $testUser['provider']],
                ['provider_user_id' => $testUser['provider_user_id']],
            );
        }

        $this->call(ModeratorUserSeeder::class);
    }
}
