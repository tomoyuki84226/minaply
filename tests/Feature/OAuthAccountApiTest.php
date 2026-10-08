<?php

namespace Tests\Feature;

use App\Enums\OAuthProvider;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OAuthAccountApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_can_unlink_an_oauth_account(): void
    {
        $user = User::factory()->x('x-account')->discord('discord-account')->create();

        $this->actingAs($user)
            ->deleteJson(route('api.oauth.accounts.destroy', OAuthProvider::Discord))
            ->assertNoContent();

        $this->assertDatabaseMissing('auth_accounts', [
            'user_id' => $user->id,
            'provider' => 'discord',
            'provider_user_id' => 'discord-account',
        ]);
        $this->assertDatabaseHas('auth_accounts', [
            'user_id' => $user->id,
            'provider' => 'x',
            'provider_user_id' => 'x-account',
        ]);
    }

    public function test_authenticated_user_cannot_unlink_the_last_oauth_account(): void
    {
        $user = User::factory()->x('x-account')->create();

        $this->actingAs($user)
            ->deleteJson(route('api.oauth.accounts.destroy', OAuthProvider::X))
            ->assertConflict()
            ->assertExactJson([
                'message' => '最後のサービス連携は解除できません。',
            ]);

        $this->assertDatabaseHas('auth_accounts', [
            'user_id' => $user->id,
            'provider' => 'x',
            'provider_user_id' => 'x-account',
        ]);
    }

    public function test_authenticated_user_cannot_unlink_an_unlinked_provider(): void
    {
        $user = User::factory()->x('x-account')->discord('discord-account')->create();

        $this->actingAs($user)
            ->deleteJson(route('api.oauth.accounts.destroy', OAuthProvider::Google))
            ->assertNotFound()
            ->assertExactJson([
                'message' => 'このサービスは連携されていません。',
            ]);

        $this->assertDatabaseCount('auth_accounts', 2);
    }

    public function test_guest_cannot_unlink_an_oauth_account(): void
    {
        $user = User::factory()->x('x-account')->discord('discord-account')->create();

        $this->deleteJson(route('api.oauth.accounts.destroy', OAuthProvider::Discord))
            ->assertUnauthorized();

        $this->assertDatabaseCount('auth_accounts', 2);
    }

    public function test_unknown_provider_is_not_found(): void
    {
        $user = User::factory()->x('x-account')->discord('discord-account')->create();

        $this->actingAs($user)
            ->deleteJson('/api/oauth/accounts/unknown')
            ->assertNotFound();

        $this->assertDatabaseCount('auth_accounts', 2);
    }
}
