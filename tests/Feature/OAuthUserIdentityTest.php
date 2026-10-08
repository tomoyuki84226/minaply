<?php

namespace Tests\Feature;

use App\Enums\OAuthProvider;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OAuthUserIdentityTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_user_id_is_stored_on_user(): void
    {
        $user = User::factory()->x('xxxxxxxxxxxxxx')->create();

        $this->assertMatchesRegularExpression('/^[0-9A-Za-z]{22}$/', $user->user_id);
        $this->assertSame(OAuthProvider::X, $user->oauthAccounts()->sole()->provider);
    }

    public function test_user_can_be_found_by_public_user_id(): void
    {
        $user = User::factory()->discord('yyyyyyyyyyy')->create();

        $resolvedUser = User::findByUserId($user->user_id);

        $this->assertTrue($user->is($resolvedUser));
        $this->assertNull(User::findByUserId('invalid'));
    }

    public function test_oauth_user_can_use_laravel_session_authentication(): void
    {
        $user = User::factory()->discord()->create();

        $this->actingAs($user);

        $this->assertAuthenticatedAs($user);
    }

    public function test_google_user_can_be_found_by_public_user_id(): void
    {
        $user = User::factory()->google('google-subject-id')->create();

        $resolvedUser = User::findByUserId($user->user_id);

        $this->assertTrue($user->is($resolvedUser));
        $this->assertSame(OAuthProvider::Google, $resolvedUser->oauthAccounts()->sole()->provider);
    }

    public function test_same_provider_identity_cannot_be_registered_twice(): void
    {
        User::factory()->x('123456789')->create();

        $this->expectException(UniqueConstraintViolationException::class);

        User::factory()->x('123456789')->create();
    }

    public function test_user_id_cannot_be_registered_twice(): void
    {
        User::factory()->create(['user_id' => 'duplicate-user-id']);

        $this->expectException(UniqueConstraintViolationException::class);

        User::factory()->create(['user_id' => 'duplicate-user-id']);
    }
}
