<?php

namespace Tests\Feature;

use App\Data\OAuthUser;
use App\Enums\AuthenticationEventType;
use App\Enums\OAuthProvider;
use App\Enums\UserStatus;
use App\Http\Controllers\OAuthLoginController;
use App\Http\Middleware\EnsureBrowserId;
use App\Models\AuthenticationEvent;
use App\Models\OAuthAccount;
use App\Models\User;
use App\Services\OAuth\DiscordOAuthClient;
use App\Services\OAuth\XOAuthClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Mockery;
use Mockery\MockInterface;
use RuntimeException;
use Tests\TestCase;

class OAuthLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withHeader('Origin', 'http://localhost');
        $this->withCredentials();
    }

    public function test_laravel_login_route_is_not_defined(): void
    {
        $this->assertFalse(Route::has('login'));
    }

    public function test_authenticated_user_cannot_start_oauth_for_an_already_linked_service(): void
    {
        $user = User::factory()->x()->create();

        $this->mock(XOAuthClient::class, function (MockInterface $mock): void {
            $mock->shouldNotReceive('authorizationUrl');
        });

        $this->actingAs($user)
            ->postJson(route('api.oauth.x.authorization-url'))
            ->assertConflict()
            ->assertExactJson([
                'message' => 'このサービスは既に連携されています。',
            ]);
    }

    public function test_x_login_redirects_to_x(): void
    {
        $this->mock(XOAuthClient::class, function (MockInterface $mock): void {
            $mock->shouldReceive('authorizationUrl')
                ->once()
                ->with(route('oauth.x.callback'))
                ->andReturn('https://x.com/i/oauth2/authorize?client_id=test');
        });

        $returnUrl = route('home').'?from=login';

        $this->postJson(route('api.oauth.x.authorization-url'), [
            'return_url' => $returnUrl,
        ])
            ->assertOk()
            ->assertSessionHas(OAuthLoginController::OAUTH_RETURN_URL_SESSION_KEY, $returnUrl)
            ->assertExactJson([
                'redirect_url' => 'https://x.com/i/oauth2/authorize?client_id=test',
            ]);
    }

    public function test_oauth_start_does_not_store_an_external_return_url(): void
    {
        $this->mock(XOAuthClient::class, function (MockInterface $mock): void {
            $mock->shouldReceive('authorizationUrl')
                ->once()
                ->andReturn('https://x.com/i/oauth2/authorize?client_id=test');
        });

        $this->withSession([
            OAuthLoginController::OAUTH_RETURN_URL_SESSION_KEY => route('home'),
        ])->postJson(route('api.oauth.x.authorization-url'), [
            'return_url' => 'https://example.com/elsewhere',
        ])->assertOk()
            ->assertSessionMissing(OAuthLoginController::OAUTH_RETURN_URL_SESSION_KEY);
    }

    public function test_discord_login_redirects_to_discord(): void
    {
        $this->mock(DiscordOAuthClient::class, function (MockInterface $mock): void {
            $mock->shouldReceive('authorizationUrl')
                ->once()
                ->with(route('oauth.discord.callback'))
                ->andReturn('https://discord.com/api/oauth2/authorize?client_id=test');
        });

        $this->postJson(route('api.oauth.discord.authorization-url'))
            ->assertOk()
            ->assertExactJson([
                'redirect_url' => 'https://discord.com/api/oauth2/authorize?client_id=test',
            ]);
    }

    public function test_oauth_start_browser_rate_limit_is_shared_between_providers(): void
    {
        config()->set('auth_rate_limit.oauth_start.browser.short_window', 2);
        config()->set('auth_rate_limit.oauth_start.browser.per_hour', 100);
        config()->set('auth_rate_limit.oauth_start.ip.short_window', 100);
        config()->set('auth_rate_limit.oauth_start.ip.per_hour', 100);

        $this->mock(XOAuthClient::class, function (MockInterface $mock): void {
            $mock->shouldReceive('authorizationUrl')
                ->twice()
                ->andReturn('https://x.com/i/oauth2/authorize?client_id=test');
        });
        $this->mock(DiscordOAuthClient::class, function (MockInterface $mock): void {
            $mock->shouldNotReceive('authorizationUrl');
        });

        $browserId = str_repeat('a', 64);

        $this->withCookie(EnsureBrowserId::COOKIE_NAME, $browserId)
            ->postJson(route('api.oauth.x.authorization-url'))
            ->assertOk();
        $this->withCookie(EnsureBrowserId::COOKIE_NAME, $browserId)
            ->postJson(route('api.oauth.x.authorization-url'))
            ->assertOk();
        $this->withCookie(EnsureBrowserId::COOKIE_NAME, $browserId)
            ->postJson(route('api.oauth.discord.authorization-url'))
            ->assertStatus(429)
            ->assertHeader('Retry-After');
    }

    public function test_oauth_start_ip_rate_limit_cannot_be_avoided_by_changing_browser_id(): void
    {
        config()->set('auth_rate_limit.oauth_start.browser.short_window', 1);
        config()->set('auth_rate_limit.oauth_start.browser.per_hour', 100);
        config()->set('auth_rate_limit.oauth_start.ip.short_window', 2);
        config()->set('auth_rate_limit.oauth_start.ip.per_hour', 100);

        $this->mock(XOAuthClient::class, function (MockInterface $mock): void {
            $mock->shouldReceive('authorizationUrl')
                ->twice()
                ->andReturn('https://x.com/i/oauth2/authorize?client_id=test');
        });

        foreach (['a', 'b'] as $browserIdCharacter) {
            $this->withCookie(EnsureBrowserId::COOKIE_NAME, str_repeat($browserIdCharacter, 64))
                ->postJson(route('api.oauth.x.authorization-url'))
                ->assertOk();
        }

        $this->withCookie(EnsureBrowserId::COOKIE_NAME, str_repeat('c', 64))
            ->postJson(route('api.oauth.x.authorization-url'))
            ->assertStatus(429);
    }

    public function test_oauth_callback_has_a_separate_browser_rate_limit(): void
    {
        config()->set('auth_rate_limit.oauth_callback.browser.short_window', 2);
        config()->set('auth_rate_limit.oauth_callback.browser.per_hour', 100);
        config()->set('auth_rate_limit.oauth_callback.ip.short_window', 100);
        config()->set('auth_rate_limit.oauth_callback.ip.per_hour', 100);

        $this->mock(XOAuthClient::class, function (MockInterface $mock): void {
            $mock->shouldReceive('userFromCallback')
                ->twice()
                ->andReturn(null);
        });

        $browserId = str_repeat('a', 64);

        $this->withCookie(EnsureBrowserId::COOKIE_NAME, $browserId)
            ->get(route('oauth.x.callback'))
            ->assertRedirect(route('home'));
        $this->withCookie(EnsureBrowserId::COOKIE_NAME, $browserId)
            ->get(route('oauth.x.callback'))
            ->assertRedirect(route('home'));
        $this->withCookie(EnsureBrowserId::COOKIE_NAME, $browserId)
            ->get(route('oauth.x.callback'))
            ->assertStatus(429);
    }

    public function test_x_callback_logs_new_user_in_and_discards_return_url_for_profile(): void
    {
        $this->mock(XOAuthClient::class, function (MockInterface $mock): void {
            $mock->shouldReceive('userFromCallback')
                ->once()
                ->with(Mockery::type(Request::class), route('oauth.x.callback'))
                ->andReturn(new OAuthUser(
                    provider: OAuthProvider::X,
                    providerUserId: '123456789',
                    displayName: 'X User',
                    avatarUrl: 'https://example.com/x.png',
                ));
        });

        $response = $this->withSession([
            OAuthLoginController::OAUTH_RETURN_URL_SESSION_KEY => route('home').'?restore=1',
        ])->get(route('oauth.x.callback', [
            'code' => 'code',
            'state' => 'state',
        ]));

        $response->assertHeader('X-Request-ID')
            ->assertSessionMissing(OAuthLoginController::OAUTH_RETURN_URL_SESSION_KEY);

        $browserIdCookie = $response->getCookie(EnsureBrowserId::COOKIE_NAME);

        $this->assertNotNull($browserIdCookie);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $browserIdCookie->getValue());
        $this->assertTrue($browserIdCookie->isHttpOnly());
        $this->assertSame('lax', $browserIdCookie->getSameSite());

        $user = OAuthAccount::query()
            ->where('provider', OAuthProvider::X)
            ->where('provider_user_id', '123456789')
            ->sole()
            ->user;

        $this->assertNotNull($user);
        $response->assertRedirect('/user/'.$user->user_id);
        $this->assertMatchesRegularExpression('/^[0-9A-Za-z]{22}$/', $user->user_id);
        $this->assertSame(UserStatus::Active, $user->status);
        $this->assertSame('X User', $user->display_name);
        $this->assertDatabaseHas('auth_accounts', [
            'user_id' => $user->id,
            'provider' => 'x',
            'provider_user_id' => '123456789',
        ]);
        $this->assertAuthenticatedAs($user);

        $event = AuthenticationEvent::query()->sole();

        $this->assertSame($user->id, $event->user_id);
        $this->assertSame(AuthenticationEventType::Success, $event->event_type);
        $this->assertSame(OAuthProvider::X, $event->login_method);
        $this->assertSame('123456789', $event->provider_user_id);
        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $event->request_id);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $event->session_id_hash);
        $this->assertSame(hash('sha256', $browserIdCookie->getValue()), $event->browser_id_hash);
        $this->assertSame('127.0.0.1', $event->ip_address);
        $this->assertNull($event->failure_reason);
    }

    public function test_existing_oauth_user_profile_is_not_updated_on_login(): void
    {
        $user = User::factory()->x('123456789')->create([
            'display_name' => 'Original Name',
            'avatar_url' => 'https://example.com/original.png',
        ]);

        $this->mock(XOAuthClient::class, function (MockInterface $mock): void {
            $mock->shouldReceive('userFromCallback')
                ->once()
                ->andReturn(new OAuthUser(
                    provider: OAuthProvider::X,
                    providerUserId: '123456789',
                    displayName: 'Updated Name',
                    avatarUrl: 'https://example.com/updated.png',
                ));
        });

        $returnUrl = route('home').'?restored=1#latest';

        $this->withSession([
            OAuthLoginController::OAUTH_RETURN_URL_SESSION_KEY => $returnUrl,
        ])->get(route('oauth.x.callback'))
            ->assertRedirect($returnUrl)
            ->assertSessionMissing(OAuthLoginController::OAUTH_RETURN_URL_SESSION_KEY);

        $user->refresh();

        $this->assertSame('Original Name', $user->display_name);
        $this->assertSame('https://example.com/original.png', $user->avatar_url);
    }

    public function test_authenticated_user_can_link_an_unlinked_oauth_service(): void
    {
        $user = User::factory()->x()->create();

        $this->mock(DiscordOAuthClient::class, function (MockInterface $mock): void {
            $mock->shouldReceive('userFromCallback')
                ->once()
                ->andReturn(new OAuthUser(
                    provider: OAuthProvider::Discord,
                    providerUserId: '987654321',
                    displayName: 'Discord User',
                    avatarUrl: null,
                ));
        });

        $this->actingAs($user)
            ->withSession([
                OAuthLoginController::OAUTH_LINK_USER_SESSION_PREFIX.'discord' => $user->id,
            ])
            ->get(route('oauth.discord.callback'))
            ->assertRedirect(route('home'));

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseHas('auth_accounts', [
            'user_id' => $user->id,
            'provider' => 'discord',
            'provider_user_id' => '987654321',
        ]);
        $this->assertAuthenticatedAs($user);
    }

    public function test_authenticated_user_cannot_link_a_second_account_for_the_same_service(): void
    {
        $user = User::factory()->x('original-x-account')->create();

        $this->mock(XOAuthClient::class, function (MockInterface $mock): void {
            $mock->shouldReceive('userFromCallback')
                ->once()
                ->andReturn(new OAuthUser(
                    provider: OAuthProvider::X,
                    providerUserId: 'second-x-account',
                    displayName: 'Another X User',
                    avatarUrl: null,
                ));
        });

        $this->actingAs($user)
            ->withSession([
                OAuthLoginController::OAUTH_LINK_USER_SESSION_PREFIX.'x' => $user->id,
            ])
            ->get(route('oauth.x.callback'))
            ->assertRedirect(route('home'))
            ->assertSessionHas('oauth_error', 'このサービスは既に連携されています。');

        $this->assertDatabaseCount('auth_accounts', 1);
        $this->assertDatabaseHas('authentication_events', [
            'user_id' => $user->id,
            'event_type' => 'failed',
            'login_method' => 'x',
            'provider_user_id' => 'second-x-account',
            'failure_reason' => 'provider_already_linked',
        ]);
    }

    public function test_authenticated_user_cannot_link_an_oauth_account_owned_by_another_user(): void
    {
        $user = User::factory()->x()->create();
        $otherUser = User::factory()->discord('owned-discord-account')->create();

        $this->mock(DiscordOAuthClient::class, function (MockInterface $mock): void {
            $mock->shouldReceive('userFromCallback')
                ->once()
                ->andReturn(new OAuthUser(
                    provider: OAuthProvider::Discord,
                    providerUserId: 'owned-discord-account',
                    displayName: 'Owned Discord User',
                    avatarUrl: null,
                ));
        });

        $this->actingAs($user)
            ->withSession([
                OAuthLoginController::OAUTH_LINK_USER_SESSION_PREFIX.'discord' => $user->id,
            ])
            ->get(route('oauth.discord.callback'))
            ->assertRedirect(route('home'))
            ->assertSessionHas('oauth_error', 'このOAuthアカウントは別のユーザーに連携されています。');

        $this->assertDatabaseCount('auth_accounts', 2);
        $this->assertSame(
            $otherUser->id,
            OAuthAccount::query()
                ->where('provider', OAuthProvider::Discord)
                ->where('provider_user_id', 'owned-discord-account')
                ->sole()
                ->user_id,
        );
        $this->assertDatabaseHas('authentication_events', [
            'user_id' => $user->id,
            'event_type' => 'failed',
            'login_method' => 'discord',
            'provider_user_id' => 'owned-discord-account',
            'failure_reason' => 'oauth_account_already_linked',
        ]);
    }

    public function test_initial_oauth_login_rolls_back_user_when_account_creation_fails(): void
    {
        $this->mock(XOAuthClient::class, function (MockInterface $mock): void {
            $mock->shouldReceive('userFromCallback')
                ->once()
                ->andReturn(new OAuthUser(
                    provider: OAuthProvider::X,
                    providerUserId: '123456789',
                    displayName: 'X User',
                    avatarUrl: null,
                ));
        });

        OAuthAccount::creating(function (): never {
            throw new RuntimeException('Failed to create an OAuth account.');
        });

        $this->get(route('oauth.x.callback'))
            ->assertRedirect(route('home'))
            ->assertSessionHas('oauth_error');

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('auth_accounts', 0);
    }

    public function test_suspended_oauth_user_can_log_in(): void
    {
        $user = User::factory()->x('123456789')->create([
            'status' => UserStatus::Suspended,
        ]);

        $this->mock(XOAuthClient::class, function (MockInterface $mock): void {
            $mock->shouldReceive('userFromCallback')
                ->once()
                ->andReturn(new OAuthUser(
                    provider: OAuthProvider::X,
                    providerUserId: '123456789',
                    displayName: 'Suspended User',
                    avatarUrl: null,
                ));
        });

        $this->get(route('oauth.x.callback'))
            ->assertRedirect(route('home'));

        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('authentication_events', [
            'user_id' => $user->id,
            'event_type' => 'success',
            'login_method' => 'x',
            'provider_user_id' => '123456789',
            'failure_reason' => null,
        ]);
    }

    public function test_deleted_oauth_user_cannot_log_in(): void
    {
        $user = User::factory()->x('123456789')->create([
            'status' => UserStatus::Deleted,
        ]);

        $this->mock(XOAuthClient::class, function (MockInterface $mock): void {
            $mock->shouldReceive('userFromCallback')
                ->once()
                ->andReturn(new OAuthUser(
                    provider: OAuthProvider::X,
                    providerUserId: '123456789',
                    displayName: 'Deleted User',
                    avatarUrl: null,
                ));
        });

        $this->get(route('oauth.x.callback'))
            ->assertRedirect(route('home'))
            ->assertSessionHas('oauth_error');

        $this->assertGuest();
        $this->assertDatabaseHas('authentication_events', [
            'user_id' => $user->id,
            'event_type' => 'failed',
            'login_method' => 'x',
            'provider_user_id' => '123456789',
            'failure_reason' => 'user_deleted',
        ]);
    }

    public function test_deleted_authenticated_user_is_logged_out_on_the_next_request(): void
    {
        $user = User::factory()->x()->create([
            'status' => UserStatus::Deleted,
        ]);

        $this->actingAs($user)
            ->get(route('home'))
            ->assertRedirect(route('home'));

        $this->assertGuest();
    }

    public function test_discord_callback_logs_new_user_in_and_redirects_to_profile(): void
    {
        $this->mock(DiscordOAuthClient::class, function (MockInterface $mock): void {
            $mock->shouldReceive('userFromCallback')
                ->once()
                ->with(Mockery::type(Request::class), route('oauth.discord.callback'))
                ->andReturn(new OAuthUser(
                    provider: OAuthProvider::Discord,
                    providerUserId: '987654321',
                    displayName: 'Discord User',
                    avatarUrl: 'https://example.com/discord.png',
                ));
        });

        $response = $this->get(route('oauth.discord.callback', [
            'code' => 'code',
            'state' => 'state',
        ]));

        $user = OAuthAccount::query()
            ->where('provider', OAuthProvider::Discord)
            ->where('provider_user_id', '987654321')
            ->sole()
            ->user;

        $this->assertNotNull($user);
        $response->assertRedirect('/user/'.$user->user_id);
        $this->assertSame('Discord User', $user->display_name);
        $this->assertAuthenticatedAs($user);

        $this->assertDatabaseHas('authentication_events', [
            'user_id' => $user->id,
            'event_type' => 'success',
            'login_method' => 'discord',
            'provider_user_id' => '987654321',
            'failure_reason' => null,
        ]);
    }

    public function test_cancelled_oauth_callback_records_failed_event(): void
    {
        $this->mock(XOAuthClient::class, function (MockInterface $mock): void {
            $mock->shouldReceive('userFromCallback')
                ->once()
                ->andReturn(null);
        });

        $response = $this->get(route('oauth.x.callback'));

        $response->assertRedirect(route('home'));

        $this->assertDatabaseHas('authentication_events', [
            'user_id' => null,
            'event_type' => 'failed',
            'login_method' => 'x',
            'provider_user_id' => null,
            'request_id' => $response->headers->get('X-Request-ID'),
            'failure_reason' => 'oauth_cancelled',
        ]);
    }

    public function test_logout_api_ends_session(): void
    {
        $user = User::factory()->x()->create();
        $browserId = str_repeat('a', 64);

        $response = $this->withCookie(EnsureBrowserId::COOKIE_NAME, $browserId)
            ->actingAs($user)
            ->postJson(route('api.logout'))
            ->assertNoContent();

        $this->assertGuest('web');
        $this->assertDatabaseHas('authentication_events', [
            'user_id' => $user->id,
            'event_type' => 'logout',
            'login_method' => 'x',
            'provider_user_id' => $user->oauthAccounts()->sole()->provider_user_id,
            'request_id' => $response->headers->get('X-Request-ID'),
            'browser_id_hash' => hash('sha256', $browserId),
            'failure_reason' => null,
        ]);
    }

    public function test_guest_cannot_use_logout_api(): void
    {
        $this->postJson(route('api.logout'))
            ->assertUnauthorized();
    }

    public function test_invalid_browser_id_cookie_is_replaced(): void
    {
        $response = $this->withCookie(EnsureBrowserId::COOKIE_NAME, 'invalid')
            ->get(route('home'));

        $browserIdCookie = $response->getCookie(EnsureBrowserId::COOKIE_NAME);

        $this->assertNotNull($browserIdCookie);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $browserIdCookie->getValue());
        $this->assertNotSame('invalid', $browserIdCookie->getValue());
    }
}
