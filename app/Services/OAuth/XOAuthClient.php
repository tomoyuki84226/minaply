<?php

namespace App\Services\OAuth;

use App\Data\OAuthUser;
use App\Enums\OAuthProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class XOAuthClient
{
    private const AUTHORIZE_URL = 'https://x.com/i/oauth2/authorize';

    private const TOKEN_URL = 'https://api.x.com/2/oauth2/token';

    private const USER_URL = 'https://api.x.com/2/users/me';

    public function authorizationUrl(string $callbackUrl): string
    {
        $state = Str::random(64);
        $codeVerifier = Str::random(64);

        session([
            'oauth.x.state' => $state,
            'oauth.x.code_verifier' => $codeVerifier,
        ]);

        return self::AUTHORIZE_URL.'?'.http_build_query([
            'response_type' => 'code',
            'client_id' => $this->clientId(),
            'redirect_uri' => $callbackUrl,
            'scope' => 'users.read',
            'state' => $state,
            'code_challenge' => $this->codeChallenge($codeVerifier),
            'code_challenge_method' => 'S256',
        ]);
    }

    public function userFromCallback(Request $request, string $callbackUrl): ?OAuthUser
    {
        $expectedState = session()->pull('oauth.x.state');
        $codeVerifier = session()->pull('oauth.x.code_verifier');
        $state = $request->string('state')->toString();

        if (! is_string($expectedState)
            || ! is_string($codeVerifier)
            || $state === ''
            || ! hash_equals($expectedState, $state)) {
            throw new RuntimeException('XのOAuthセッションを確認できませんでした。');
        }

        if ($request->filled('error')) {
            return null;
        }

        $validated = $request->validate([
            'code' => ['required', 'string'],
        ]);

        $accessToken = Http::asForm()
            ->acceptJson()
            ->withBasicAuth($this->clientId(), $this->clientSecret())
            ->post(self::TOKEN_URL, [
                'grant_type' => 'authorization_code',
                'code' => $validated['code'],
                'redirect_uri' => $callbackUrl,
                'code_verifier' => $codeVerifier,
            ])
            ->throw()
            ->json('access_token');

        if (! is_string($accessToken) || $accessToken === '') {
            throw new RuntimeException('Xからアクセストークンを取得できませんでした。');
        }

        $account = Http::acceptJson()
            ->withToken($accessToken)
            ->get(self::USER_URL, [
                'user.fields' => 'name,profile_image_url',
            ])
            ->throw()
            ->json('data');

        if (! is_array($account)) {
            throw new RuntimeException('Xのユーザー情報を取得できませんでした。');
        }

        $providerUserId = $account['id'] ?? null;

        if (! is_string($providerUserId) || $providerUserId === '') {
            throw new RuntimeException('Xのユーザー情報を取得できませんでした。');
        }

        $displayName = $account['name'] ?? null;
        $avatarUrl = $account['profile_image_url'] ?? null;

        return new OAuthUser(
            provider: OAuthProvider::X,
            providerUserId: $providerUserId,
            displayName: is_string($displayName) && $displayName !== '' ? $displayName : null,
            avatarUrl: is_string($avatarUrl) && $avatarUrl !== '' ? $avatarUrl : null,
        );
    }

    private function codeChallenge(string $codeVerifier): string
    {
        return rtrim(strtr(
            base64_encode(hash('sha256', $codeVerifier, true)),
            '+/',
            '-_',
        ), '=');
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
        $credential = config("services.x.{$key}");

        if (! is_string($credential) || $credential === '') {
            throw new RuntimeException('XのOAuth設定がありません。');
        }

        return $credential;
    }
}
