<?php

namespace App\Data;

use App\Enums\OAuthProvider;

readonly class OAuthUser
{
    public function __construct(
        public OAuthProvider $provider,
        public string $providerUserId,
        public ?string $displayName,
        public ?string $avatarUrl,
    ) {}
}
