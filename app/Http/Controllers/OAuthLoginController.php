<?php

namespace App\Http\Controllers;

use App\Data\OAuthUser;
use App\Enums\AuthenticationEventType;
use App\Enums\OAuthProvider;
use App\Enums\UserStatus;
use App\Models\OAuthAccount;
use App\Models\User;
use App\Services\AuthenticationEventRecorder;
use App\Services\OAuth\DiscordOAuthClient;
use App\Services\OAuth\GoogleOAuthClient;
use App\Services\OAuth\XOAuthClient;
use App\Support\IdGenerator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Throwable;

class OAuthLoginController extends Controller
{
    public const AUTHENTICATION_PROVIDER_SESSION_KEY = 'authentication_provider';

    public const OAUTH_LINK_USER_SESSION_PREFIX = 'oauth_link_user.';

    public const OAUTH_RETURN_URL_SESSION_KEY = 'oauth_return_url';

    public function __construct(
        private readonly AuthenticationEventRecorder $authenticationEventRecorder,
    ) {}

    public function xAuthorizationUrl(Request $request, XOAuthClient $client): JsonResponse
    {
        return $this->oauthAuthorizationUrl(
            $request,
            OAuthProvider::X,
            fn (): string => $client->authorizationUrl(route('oauth.x.callback')),
        );
    }

    public function xCallback(Request $request, XOAuthClient $client): RedirectResponse
    {
        return $this->oauthCallback(
            $request,
            OAuthProvider::X,
            fn (): ?OAuthUser => $client->userFromCallback(
                $request,
                route('oauth.x.callback'),
            ),
        );
    }

    public function discordAuthorizationUrl(Request $request, DiscordOAuthClient $client): JsonResponse
    {
        return $this->oauthAuthorizationUrl(
            $request,
            OAuthProvider::Discord,
            fn (): string => $client->authorizationUrl(route('oauth.discord.callback')),
        );
    }

    public function discordCallback(Request $request, DiscordOAuthClient $client): RedirectResponse
    {
        return $this->oauthCallback(
            $request,
            OAuthProvider::Discord,
            fn (): ?OAuthUser => $client->userFromCallback(
                $request,
                route('oauth.discord.callback'),
            ),
        );
    }

    public function googleAuthorizationUrl(Request $request, GoogleOAuthClient $client): JsonResponse
    {
        return $this->oauthAuthorizationUrl(
            $request,
            OAuthProvider::Google,
            fn (): string => $client->authorizationUrl(route('oauth.google.callback')),
        );
    }

    public function googleCallback(Request $request, GoogleOAuthClient $client): RedirectResponse
    {
        return $this->oauthCallback(
            $request,
            OAuthProvider::Google,
            fn (): ?OAuthUser => $client->userFromCallback(
                $request,
                route('oauth.google.callback'),
            ),
        );
    }

    public function logout(Request $request): Response
    {
        $user = $request->user();
        $provider = OAuthProvider::tryFrom((string) $request->session()->get(
            self::AUTHENTICATION_PROVIDER_SESSION_KEY,
        ));
        $oauthAccount = $provider === null
            ? $user->oauthAccounts()->select(['provider', 'provider_user_id'])->firstOrFail()
            : $user->oauthAccounts()
                ->select(['provider', 'provider_user_id'])
                ->where('provider', $provider)
                ->firstOrFail();
        $provider ??= $oauthAccount->provider;

        $this->recordAuthenticationEvent(
            $request,
            AuthenticationEventType::Logout,
            $provider,
            $user,
            providerUserId: $oauthAccount->provider_user_id,
        );

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }

    /** @param callable(): string $getUrl */
    private function oauthAuthorizationUrl(
        Request $request,
        OAuthProvider $provider,
        callable $getUrl,
    ): JsonResponse {
        if ($request->user()?->oauthAccounts()->where('provider', $provider)->exists()) {
            return response()->json([
                'message' => 'このサービスは既に連携されています。',
            ], 409);
        }

        $linkSessionKey = self::OAUTH_LINK_USER_SESSION_PREFIX.$provider->value;

        if ($request->user() === null) {
            $request->session()->forget($linkSessionKey);
        } else {
            $request->session()->put($linkSessionKey, $request->user()->getKey());
        }

        $this->rememberReturnUrl($request);

        try {
            return response()->json([
                'redirect_url' => $getUrl(),
            ]);
        } catch (Throwable $exception) {
            $request->session()->forget($linkSessionKey);
            $request->session()->forget(self::OAUTH_RETURN_URL_SESSION_KEY);
            report($exception);

            return response()->json([
                'message' => 'ログインを開始できませんでした。',
            ], 500);
        }
    }

    /** @param callable(): ?OAuthUser $getOAuthUser */
    private function oauthCallback(
        Request $request,
        OAuthProvider $loginMethod,
        callable $getOAuthUser,
    ): RedirectResponse {
        $user = null;
        $providerUserId = null;
        $isFirstLogin = false;
        $returnUrl = $request->session()->pull(self::OAUTH_RETURN_URL_SESSION_KEY);
        $linkUserId = $request->session()->pull(
            self::OAUTH_LINK_USER_SESSION_PREFIX.$loginMethod->value,
        );

        try {
            $oauthUser = $getOAuthUser();

            if ($oauthUser === null) {
                $this->recordAuthenticationEvent(
                    $request,
                    AuthenticationEventType::Failed,
                    $loginMethod,
                    failureReason: 'oauth_cancelled',
                );

                return $this->redirectToReturnUrl($returnUrl);
            }

            $providerUserId = $oauthUser->providerUserId;

            if ($oauthUser->provider !== $loginMethod) {
                throw new \RuntimeException('OAuthプロバイダが一致しません。');
            }

            $oauthAccount = OAuthAccount::query()
                ->select(['id', 'user_id', 'provider', 'provider_user_id'])
                ->with(['user:id,status'])
                ->where('provider', $oauthUser->provider)
                ->where('provider_user_id', $oauthUser->providerUserId)
                ->first();

            $authenticatedUser = $request->user();

            if ($linkUserId !== null
                && ($authenticatedUser === null || $authenticatedUser->getKey() !== $linkUserId)) {
                $this->recordAuthenticationEvent(
                    $request,
                    AuthenticationEventType::Failed,
                    $loginMethod,
                    $authenticatedUser,
                    'oauth_link_session_invalid',
                    $providerUserId,
                );

                return $this->redirectToReturnUrl($returnUrl)
                    ->with('oauth_error', 'ログイン状態が変わったため、サービスを追加できませんでした。');
            }

            if ($linkUserId !== null) {
                $user = $authenticatedUser;

                if ($authenticatedUser->oauthAccounts()->where('provider', $oauthUser->provider)->exists()) {
                    $this->recordAuthenticationEvent(
                        $request,
                        AuthenticationEventType::Failed,
                        $loginMethod,
                        $authenticatedUser,
                        'provider_already_linked',
                        $providerUserId,
                    );

                    return $this->redirectToReturnUrl($returnUrl)
                        ->with('oauth_error', 'このサービスは既に連携されています。');
                }

                if ($oauthAccount !== null) {
                    $this->recordAuthenticationEvent(
                        $request,
                        AuthenticationEventType::Failed,
                        $loginMethod,
                        $authenticatedUser,
                        'oauth_account_already_linked',
                        $providerUserId,
                    );

                    return $this->redirectToReturnUrl($returnUrl)
                        ->with('oauth_error', 'このOAuthアカウントは別のユーザーに連携されています。');
                }

                db_transaction(function (string $connection) use ($authenticatedUser, $oauthUser): void {
                    $user = User::on($connection)
                        ->select(['id'])
                        ->findOrFail($authenticatedUser->getKey());

                    if ($user->oauthAccounts()->where('provider', $oauthUser->provider)->exists()) {
                        throw new \RuntimeException('このサービスは既に連携されています。');
                    }

                    $oauthAccount = OAuthAccount::on($connection)->make([
                        'provider' => $oauthUser->provider,
                        'provider_user_id' => $oauthUser->providerUserId,
                    ]);
                    $oauthAccount->user()->associate($user);
                    $oauthAccount->save();
                });
            } elseif ($oauthAccount === null) {
                $isFirstLogin = true;
                $user = db_transaction(function (string $connection) use ($oauthUser): User {
                    $user = User::on($connection)->create([
                        'user_id' => IdGenerator::generate(),
                        'display_name' => $oauthUser->displayName,
                        'avatar_url' => $oauthUser->avatarUrl,
                    ]);

                    $oauthAccount = OAuthAccount::on($connection)->make([
                        'provider' => $oauthUser->provider,
                        'provider_user_id' => $oauthUser->providerUserId,
                    ]);
                    $oauthAccount->user()->associate($user);
                    $oauthAccount->save();

                    return $user;
                });
            } else {
                $user = $oauthAccount->user;
            }

            if ($user->status === UserStatus::Deleted) {
                $this->recordAuthenticationEvent(
                    $request,
                    AuthenticationEventType::Failed,
                    $loginMethod,
                    $user,
                    'user_deleted',
                    $providerUserId,
                );

                return $this->redirectToReturnUrl($returnUrl)
                    ->with('oauth_error', 'このアカウントではログインできません。');
            }

            Auth::login($user);
            $request->session()->regenerate();
            $request->session()->put(
                self::AUTHENTICATION_PROVIDER_SESSION_KEY,
                $oauthUser->provider->value,
            );
        } catch (Throwable $exception) {
            report($exception);

            $this->recordAuthenticationEvent(
                $request,
                AuthenticationEventType::Failed,
                $loginMethod,
                $user,
                'oauth_callback_exception',
                $providerUserId,
            );

            return $this->redirectToReturnUrl($returnUrl)
                ->with('oauth_error', 'ログインに失敗しました。もう一度お試しください。');
        }

        $this->recordAuthenticationEvent(
            $request,
            AuthenticationEventType::Success,
            $loginMethod,
            $user,
            providerUserId: $providerUserId,
        );

        if ($isFirstLogin) {
            return redirect('/user/'.rawurlencode($user->user_id));
        }

        return $this->redirectToReturnUrl($returnUrl);
    }

    private function rememberReturnUrl(Request $request): void
    {
        $request->session()->forget(self::OAUTH_RETURN_URL_SESSION_KEY);

        $returnUrl = $request->input('return_url');

        if (! is_string($returnUrl) || strlen($returnUrl) > 2048) {
            return;
        }

        $returnUrlParts = parse_url($returnUrl);
        $returnUrlScheme = is_array($returnUrlParts) ? ($returnUrlParts['scheme'] ?? null) : null;
        $returnUrlHost = is_array($returnUrlParts) ? ($returnUrlParts['host'] ?? null) : null;
        $returnUrlPort = is_array($returnUrlParts) ? ($returnUrlParts['port'] ?? null) : null;
        $requestPort = $request->getPort();

        if (! filter_var($returnUrl, FILTER_VALIDATE_URL)
            || ! is_string($returnUrlScheme)
            || ! is_string($returnUrlHost)
            || isset($returnUrlParts['user'])
            || isset($returnUrlParts['pass'])
            || strtolower($returnUrlScheme) !== strtolower($request->getScheme())
            || strtolower($returnUrlHost) !== strtolower($request->getHost())
            || ($returnUrlPort ?? ($returnUrlScheme === 'https' ? 443 : 80)) !== $requestPort) {
            return;
        }

        $request->session()->put(self::OAUTH_RETURN_URL_SESSION_KEY, $returnUrl);
    }

    private function redirectToReturnUrl(mixed $returnUrl): RedirectResponse
    {
        return is_string($returnUrl)
            ? redirect()->to($returnUrl)
            : redirect()->route('home');
    }

    private function recordAuthenticationEvent(
        Request $request,
        AuthenticationEventType $eventType,
        OAuthProvider $loginMethod,
        ?User $user = null,
        ?string $failureReason = null,
        ?string $providerUserId = null,
    ): void {
        try {
            $this->authenticationEventRecorder->record(
                $request,
                $eventType,
                $loginMethod,
                $user,
                $failureReason,
                $providerUserId,
            );
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
