<?php

namespace App\Services\OAuth;

use App\Data\OAuthUser;
use App\Enums\OAuthProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class GoogleOAuthClient
{
    private const AUTHORIZE_URL = 'https://accounts.google.com/o/oauth2/v2/auth';

    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const USER_URL = 'https://openidconnect.googleapis.com/v1/userinfo';

    public function authorizationUrl(string $callbackUrl): string
    {
        $state = Str::random(64);

        session(['oauth.google.state' => $state]);

        return self::AUTHORIZE_URL.'?'.http_build_query([
            'client_id' => $this->clientId(),
            'redirect_uri' => $callbackUrl,
            'response_type' => 'code',
            'scope' => 'openid profile',
            'state' => $state,
        ]);
    }

    public function userFromCallback(Request $request, string $callbackUrl): ?OAuthUser
    {
        $expectedState = session()->pull('oauth.google.state');
        $state = $request->string('state')->toString();

        if (! is_string($expectedState) || $state === '' || ! hash_equals($expectedState, $state)) {
            throw new RuntimeException('GoogleのOAuthセッションを確認できませんでした。');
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
            throw new RuntimeException('Googleからアクセストークンを取得できませんでした。');
        }

        $account = Http::acceptJson()
            ->withToken($accessToken)
            ->get(self::USER_URL)
            ->throw()
            ->json();

        $providerUserId = $account['sub'] ?? null;

        if (! is_string($providerUserId) || $providerUserId === '') {
            throw new RuntimeException('Googleのユーザー情報を取得できませんでした。');
        }

        $displayName = $account['name'] ?? null;
        $avatarUrl = $account['picture'] ?? null;

        return new OAuthUser(
            provider: OAuthProvider::Google,
            providerUserId: $providerUserId,
            displayName: is_string($displayName) && $displayName !== '' ? $displayName : null,
            avatarUrl: is_string($avatarUrl) && $avatarUrl !== '' ? $avatarUrl : null,
        );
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
        $credential = config("services.google.{$key}");

        if (! is_string($credential) || $credential === '') {
            throw new RuntimeException('GoogleのOAuth設定がありません。');
        }

        return $credential;
    }
}
