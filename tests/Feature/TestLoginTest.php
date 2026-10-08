<?php

namespace Tests\Feature;

use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class TestLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_test_login_routes_return_not_found_when_disabled(): void
    {
        config()->set('test_login.enabled', false);
        $testUser = $this->configuredTestUser();

        $this->get(route('test-login.index'))->assertNotFound();
        $this->post(route('test-login.login'), ['user' => $testUser['key']])->assertNotFound();
    }

    public function test_disabled_test_login_returns_not_found_for_authenticated_users_too(): void
    {
        config()->set('test_login.enabled', false);
        $user = User::factory()->x()->create();

        $this->actingAs($user)
            ->get(route('test-login.index'))
            ->assertNotFound();
    }

    public function test_test_login_routes_return_not_found_in_prod_even_when_enabled(): void
    {
        $this->app->detectEnvironment(fn () => 'prod');
        config()->set('test_login.enabled', true);
        $testUser = $this->configuredTestUser();
        $csrfToken = 'test-csrf-token';

        $this->get(route('test-login.index'))->assertNotFound();
        $this->withSession(['_token' => $csrfToken])
            ->post(route('test-login.login'), [
                '_token' => $csrfToken,
                'user' => $testUser['key'],
            ])
            ->assertNotFound();
    }

    public function test_test_login_page_lists_only_configured_users(): void
    {
        config()->set('test_login.enabled', true);
        $testUser = $this->configuredTestUser();
        User::factory()->discord()->create(['display_name' => 'Not Configured User']);

        $this->get(route('test-login.index'))
            ->assertOk()
            ->assertSee('name="user"', escape: false)
            ->assertSee('value="'.$testUser['key'].'"', escape: false)
            ->assertSee('選択したアカウントでログイン')
            ->assertSee($testUser['display_name'])
            ->assertSee($testUser['user_id'])
            ->assertDontSee("{{ \$testUser['provider'] }}")
            ->assertDontSee('Not Configured User');
    }

    public function test_authenticated_user_can_open_test_login_page(): void
    {
        config()->set('test_login.enabled', true);
        $testUser = $this->configuredTestUser();
        $user = User::factory()->discord()->create();

        $this->actingAs($user)
            ->get(route('test-login.index'))
            ->assertOk()
            ->assertSee($testUser['display_name']);
    }

    public function test_configured_seeded_user_can_log_in_and_session_id_is_regenerated(): void
    {
        config()->set('test_login.enabled', true);
        $testUser = $this->configuredTestUser();
        $this->seed();
        $this->withSession(['test' => 'value']);
        $previousSessionId = session()->getId();

        $this->post(route('test-login.login'), ['user' => $testUser['key']])
            ->assertRedirect(route('home'));

        $user = User::findByUserId($testUser['user_id']);

        $this->assertNotNull($user);
        $this->assertAuthenticatedAs($user);
        $this->assertNotSame($previousSessionId, session()->getId());
    }

    public function test_configured_seeded_user_can_access_stateful_api_after_login(): void
    {
        config()->set('test_login.enabled', true);
        $testUser = $this->configuredTestUser();
        $this->seed();

        $this->withHeader('Origin', 'http://minaply.local')
            ->post(route('test-login.login'), ['user' => $testUser['key']])
            ->assertRedirect(route('home'));

        Auth::forgetGuards();

        $this->withHeader('Origin', 'http://minaply.local')
            ->getJson(route('api.me.show'))
            ->assertOk()
            ->assertJsonPath('user_id', $testUser['user_id']);
    }

    public function test_unconfigured_user_cannot_log_in(): void
    {
        config()->set('test_login.enabled', true);
        User::factory()->x('not-configured')->create();

        $this->post(route('test-login.login'), ['user' => 'not-configured'])
            ->assertNotFound();

        $this->assertGuest();
    }

    public function test_missing_seeded_user_returns_to_test_login_page_with_error(): void
    {
        config()->set('test_login.enabled', true);
        $testUser = $this->configuredTestUser();

        $this->post(route('test-login.login'), ['user' => $testUser['key']])
            ->assertRedirect(route('test-login.index'))
            ->assertSessionHas('test_login_error');

        $this->assertGuest();
    }

    public function test_suspended_test_user_can_log_in(): void
    {
        config()->set('test_login.enabled', true);
        $testUser = $this->configuredTestUser();
        $this->seed();
        User::findByUserId($testUser['user_id'])->update([
            'status' => UserStatus::Suspended,
        ]);

        $this->post(route('test-login.login'), ['user' => $testUser['key']])
            ->assertRedirect(route('home'));

        $this->assertAuthenticatedAs(User::findByUserId($testUser['user_id']));
    }

    public function test_deleted_test_user_cannot_log_in(): void
    {
        config()->set('test_login.enabled', true);
        $testUser = $this->configuredTestUser();
        $this->seed();
        User::findByUserId($testUser['user_id'])->update([
            'status' => UserStatus::Deleted,
        ]);

        $this->post(route('test-login.login'), ['user' => $testUser['key']])
            ->assertRedirect(route('test-login.index'))
            ->assertSessionHas('test_login_error');

        $this->assertGuest();
    }

    /** @return array{key: string, user_id: string, provider: string, provider_user_id: string, display_name: string} */
    private function configuredTestUser(): array
    {
        $testUsers = config('test_login.users');
        $key = array_key_first($testUsers);

        return ['key' => $key, ...$testUsers[$key]];
    }
}
