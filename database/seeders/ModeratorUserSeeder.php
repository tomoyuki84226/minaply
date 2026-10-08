<?php

namespace Database\Seeders;

use App\Models\ModeratorUser;
use App\Models\User;
use Illuminate\Database\Seeder;

class ModeratorUserSeeder extends Seeder
{
    private const INITIAL_MODERATOR_USER_ID = '01K5H7EFGH7ST9VWXYZabc';

    public function run(): void
    {
        $user = User::query()
            ->select(['id'])
            ->where('user_id', self::INITIAL_MODERATOR_USER_ID)
            ->firstOrFail();

        ModeratorUser::query()->firstOrCreate([
            'user_id' => $user->getKey(),
        ]);
    }
}
