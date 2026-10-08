<?php

return [
    'enabled' => env('TEST_LOGIN_ENABLE', false),

    'users' => [
        'test-user1' => [
            'user_id' => '01K5H7ABCD7ST9VWXYZabc',
            'provider' => 'x',
            'provider_user_id' => '11111111111',
            'display_name' => 'Test User1',
        ],
        'test-user2' => [
            'user_id' => '01K5H7EFGH7ST9VWXYZabc',
            'provider' => 'discord',
            'provider_user_id' => '22222222222',
            'display_name' => 'Test User2',
        ],
    ],
];
