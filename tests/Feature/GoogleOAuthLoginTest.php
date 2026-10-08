<?php

namespace Tests\Feature;

use App\Enums\OAuthProvider;
use App\Models\OAuthAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GoogleOAuthLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.google.client_id' => 'google-client-id',
            'services.google.client_secret' => 'google-client-secret',
        ]);

        $this->withHeader('Origin', 'http://localhost');
        $this->withCredentials();
    }

    public function test_google_login_redirects_to_google_with_minimum_identity_scopes(): void
    {
        $response = $this->postJson(route('api.oauth.google.authorization-url'));

        $response->assertOk()
            ->assertJsonStructure(['redirect_url'])
            ->assertSessionHas('oauth.google.state');

        $query = [];
        parse_str(parse_url($response->json('redirect_url'), PHP_URL_QUERY), $query);

        $this->assertSame('google-client-id', $query['client_id']);
        $this->assertSame(route('oauth.google.callback'), $query['redirect_uri']);
        $this->assertSame('code', $query['response_type']);
        $this->assertSame('openid profile', $query['scope']);
        $this->assertIsString($query['state']);
        $this->assertSame(64, strlen($query['state']));
    }

    public function test_google_callback_exchanges_code_and_logs_user_in(): void
    {
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'google-access-token',
            ]),
            'https://openidconnect.googleapis.com/v1/userinfo' => Http::response([
                'sub' => 'google-subject-id',
                'name' => 'Google User',
                'picture' => 'https://example.com/google.png',
            ]),
        ]);

        $response = $this->withSession(['oauth.google.state' => 'expected-state'])
            ->get(route('oauth.google.callback', [
                'code' => 'authorization-code',
                'state' => 'expected-state',
            ]));

        $user = OAuthAccount::query()
            ->where('provider', OAuthProvider::Google)
            ->where('provider_user_id', 'google-subject-id')
            ->sole()
            ->user;

        $this->assertNotNull($user);
        $response->assertRedirect('/user/'.$user->user_id);
        $this->assertSame('Google User', $user->display_name);
        $this->assertSame('https://example.com/google.png', $user->avatar_url);
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('authentication_events', [
            'user_id' => $user->id,
            'event_type' => 'success',
            'login_method' => 'google',
            'provider_user_id' => 'google-subject-id',
            'failure_reason' => null,
        ]);

        Http::assertSent(function (Request $request): bool {
            return $request->url() === 'https://oauth2.googleapis.com/token'
                && $request->isForm()
                && $request['grant_type'] === 'authorization_code'
                && $request['client_id'] === 'google-client-id'
                && $request['client_secret'] === 'google-client-secret'
                && $request['redirect_uri'] === route('oauth.google.callback')
                && $request['code'] === 'authorization-code';
        });

        Http::assertSent(function (Request $request): bool {
            return $request->url() === 'https://openidconnect.googleapis.com/v1/userinfo'
                && $request->hasHeader('Authorization', 'Bearer google-access-token');
        });
    }

    public function test_cancelled_google_callback_records_failed_event(): void
    {
        Http::preventStrayRequests();

        $this->withSession(['oauth.google.state' => 'expected-state'])
            ->get(route('oauth.google.callback', [
                'error' => 'access_denied',
                'state' => 'expected-state',
            ]))
            ->assertRedirect(route('home'));

        $this->assertGuest();
        $this->assertDatabaseHas('authentication_events', [
            'user_id' => null,
            'event_type' => 'failed',
            'login_method' => 'google',
            'failure_reason' => 'oauth_cancelled',
        ]);
    }

    public function test_google_callback_rejects_an_invalid_state(): void
    {
        Http::preventStrayRequests();

        $this->withSession(['oauth.google.state' => 'expected-state'])
            ->get(route('oauth.google.callback', [
                'code' => 'authorization-code',
                'state' => 'different-state',
            ]))
            ->assertRedirect(route('home'))
            ->assertSessionHas('oauth_error');

        $this->assertGuest();
        $this->assertDatabaseHas('authentication_events', [
            'event_type' => 'failed',
            'login_method' => 'google',
            'failure_reason' => 'oauth_callback_exception',
        ]);
    }

    public function test_google_callback_handles_a_failed_token_exchange(): void
    {
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([], 500),
        ]);

        $this->withSession(['oauth.google.state' => 'expected-state'])
            ->get(route('oauth.google.callback', [
                'code' => 'authorization-code',
                'state' => 'expected-state',
            ]))
            ->assertRedirect(route('home'))
            ->assertSessionHas('oauth_error');

        $this->assertGuest();
        $this->assertDatabaseHas('authentication_events', [
            'event_type' => 'failed',
            'login_method' => 'google',
            'failure_reason' => 'oauth_callback_exception',
        ]);
    }

    public function test_google_callback_rejects_userinfo_without_a_subject(): void
    {
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'google-access-token',
            ]),
            'https://openidconnect.googleapis.com/v1/userinfo' => Http::response([
                'name' => 'Google User',
            ]),
        ]);

        $this->withSession(['oauth.google.state' => 'expected-state'])
            ->get(route('oauth.google.callback', [
                'code' => 'authorization-code',
                'state' => 'expected-state',
            ]))
            ->assertRedirect(route('home'))
            ->assertSessionHas('oauth_error');

        $this->assertGuest();
        $this->assertDatabaseHas('authentication_events', [
            'event_type' => 'failed',
            'login_method' => 'google',
            'failure_reason' => 'oauth_callback_exception',
        ]);
    }
}
