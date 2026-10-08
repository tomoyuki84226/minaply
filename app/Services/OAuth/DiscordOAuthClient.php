<?php

namespace App\Services\OAuth;

use App\Data\OAuthUser;
use App\Enums\OAuthProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class DiscordOAuthClient
{
    private const AUTHORIZE_URL = 'https://discord.com/api/oauth2/authorize';

    private const TOKEN_URL = 'https://discord.com/api/oauth2/token';

    private const USER_URL = 'https://discord.com/api/users/@me';

    public function authorizationUrl(string $callbackUrl): string
    {
        $clientId = $this->clientId();
        $state = Str::random(64);

        session(['oauth.discord.state' => $state]);

        return self::AUTHORIZE_URL.'?'.http_build_query([
            'client_id' => $clientId,
            'redirect_uri' => $callbackUrl,
            'response_type' => 'code',
            'scope' => 'identify',
            'state' => $state,
        ]);
    }

    public function userFromCallback(Request $request, string $callbackUrl): ?OAuthUser
    {
        $expectedState = session()->pull('oauth.discord.state');
        $state = $request->string('state')->toString();

        if (! is_string($expectedState) || $state === '' || ! hash_equals($expectedState, $state)) {
            throw new RuntimeException('DiscordのOAuthセッションを確認できませんでした。');
        }

        if ($request->filled('error')) {
            return null;
        }

        $validated = $request->validate([
            'code' => ['required', 'string'],
        ]);

        $accessToken = Http::asForm()
            ->acceptJson()
            ->post(self::TOKEN_URL, [
                'grant_type' => 'authorization_code',
                'client_id' => $this->clientId(),
                'client_secret' => $this->clientSecret(),
                'redirect_uri' => $callbackUrl,
                'code' => $validated['code'],
            ])
            ->throw()
            ->json('access_token');

        if (! is_string($accessToken) || $accessToken === '') {
            throw new RuntimeException('Discordからアクセストークンを取得できませんでした。');
        }

        $account = Http::acceptJson()
            ->withToken($accessToken)
            ->get(self::USER_URL)
            ->throw()
            ->json();

        $providerUserId = $account['id'] ?? null;

        if (! is_string($providerUserId) || $providerUserId === '') {
            throw new RuntimeException('Discordのユーザー情報を取得できませんでした。');
        }

        $avatar = $account['avatar'] ?? null;

        return new OAuthUser(
            provider: OAuthProvider::Discord,
            providerUserId: $providerUserId,
            displayName: $this->displayName($account),
            avatarUrl: is_string($avatar) && $avatar !== ''
                ? "https://cdn.discordapp.com/avatars/{$providerUserId}/{$avatar}.png"
                : null,
        );
    }

    /** @param array<string, mixed> $account */
    private function displayName(array $account): ?string
    {
        foreach (['global_name', 'username'] as $key) {
            if (isset($account[$key]) && is_string($account[$key]) && $account[$key] !== '') {
                return $account[$key];
            }
        }

        return null;
    }

    private function clientId(): string
    {
        return $this->credential('client_id');
    }

    private function clientSecret(): string
    {
        return $this->credential('client_secret');
    }

    private function credential(string $key): string
    {
        $credential = config("services.discord.{$key}");

        if (! is_string($credential) || $credential === '') {
            throw new RuntimeException('DiscordのOAuth設定がありません。');
        }

        return $credential;
    }
}
