<?php

namespace Tests\Feature;

use App\Enums\OAuthProvider;
use App\Models\OAuthAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class XOAuthLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.x.client_id' => 'x-client-id',
            'services.x.client_secret' => 'x-client-secret',
        ]);

        $this->withHeader('Origin', 'http://localhost');
        $this->withCredentials();
    }

    public function test_x_login_uses_oauth2_authorization_code_with_pkce(): void
    {
        $response = $this->postJson(route('api.oauth.x.authorization-url'));

        $response->assertOk()
            ->assertJsonStructure(['redirect_url'])
            ->assertSessionHas('oauth.x.state')
            ->assertSessionHas('oauth.x.code_verifier');

        $query = [];
        parse_str(parse_url($response->json('redirect_url'), PHP_URL_QUERY), $query);

        $codeVerifier = session('oauth.x.code_verifier');
        $expectedChallenge = rtrim(strtr(
            base64_encode(hash('sha256', $codeVerifier, true)),
            '+/',
            '-_',
        ), '=');

        $this->assertSame('code', $query['response_type']);
        $this->assertSame('x-client-id', $query['client_id']);
        $this->assertSame(route('oauth.x.callback'), $query['redirect_uri']);
        $this->assertSame('users.read', $query['scope']);
        $this->assertSame(session('oauth.x.state'), $query['state']);
        $this->assertSame($expectedChallenge, $query['code_challenge']);
        $this->assertSame('S256', $query['code_challenge_method']);
        $this->assertSame(64, strlen($codeVerifier));
    }

    public function test_x_callback_exchanges_code_with_verifier_and_logs_user_in(): void
    {
        Http::fake([
            'https://api.x.com/2/oauth2/token' => Http::response([
                'access_token' => 'x-access-token',
            ]),
            'https://api.x.com/2/users/me*' => Http::response([
                'data' => [
                    'id' => '123456789',
                    'name' => 'X User',
                    'profile_image_url' => 'https://example.com/x.png',
                ],
            ]),
        ]);

        $response = $this->withSession([
            'oauth.x.state' => 'expected-state',
            'oauth.x.code_verifier' => 'expected-code-verifier',
        ])->get(route('oauth.x.callback', [
            'code' => 'authorization-code',
            'state' => 'expected-state',
        ]));

        $user = OAuthAccount::query()
            ->where('provider', OAuthProvider::X)
            ->where('provider_user_id', '123456789')
            ->sole()
            ->user;

        $response->assertRedirect('/user/'.$user->user_id);

        $this->assertNotNull($user);
        $this->assertSame('X User', $user->display_name);
        $this->assertSame('https://example.com/x.png', $user->avatar_url);
        $this->assertAuthenticatedAs($user);
        $this->assertNull(session('oauth.x.state'));
        $this->assertNull(session('oauth.x.code_verifier'));

        Http::assertSent(function (Request $request): bool {
            return $request->url() === 'https://api.x.com/2/oauth2/token'
                && $request->isForm()
                && $request->hasHeader(
                    'Authorization',
                    'Basic '.base64_encode('x-client-id:x-client-secret'),
                )
                && $request['grant_type'] === 'authorization_code'
                && $request['code'] === 'authorization-code'
                && $request['redirect_uri'] === route('oauth.x.callback')
                && $request['code_verifier'] === 'expected-code-verifier';
        });

        Http::assertSent(function (Request $request): bool {
            return str_starts_with($request->url(), 'https://api.x.com/2/users/me?')
                && $request->hasHeader('Authorization', 'Bearer x-access-token')
                && $request->data()['user.fields'] === 'name,profile_image_url';
        });
    }

    public function test_x_callback_rejects_an_invalid_state_without_exchanging_code(): void
    {
        Http::preventStrayRequests();

        $this->withSession([
            'oauth.x.state' => 'expected-state',
            'oauth.x.code_verifier' => 'expected-code-verifier',
        ])->get(route('oauth.x.callback', [
            'code' => 'authorization-code',
            'state' => 'different-state',
        ]))->assertRedirect(route('home'))
            ->assertSessionHas('oauth_error');

        $this->assertGuest();
        $this->assertDatabaseHas('authentication_events', [
            'event_type' => 'failed',
            'login_method' => 'x',
            'failure_reason' => 'oauth_callback_exception',
        ]);
    }

    public function test_cancelled_x_callback_consumes_the_oauth_session(): void
    {
        Http::preventStrayRequests();

        $this->withSession([
            'oauth.x.state' => 'expected-state',
            'oauth.x.code_verifier' => 'expected-code-verifier',
        ])->get(route('oauth.x.callback', [
            'error' => 'access_denied',
            'state' => 'expected-state',
        ]))->assertRedirect(route('home'));

        $this->assertGuest();
        $this->assertNull(session('oauth.x.state'));
        $this->assertNull(session('oauth.x.code_verifier'));
        $this->assertDatabaseHas('authentication_events', [
            'event_type' => 'failed',
            'login_method' => 'x',
            'failure_reason' => 'oauth_cancelled',
        ]);
    }
}
