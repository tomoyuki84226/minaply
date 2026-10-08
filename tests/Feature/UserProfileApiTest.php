<?php

namespace Tests\Feature;

use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserProfileApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withHeader('Origin', 'http://minaply.local');
    }

    public function test_spa_fallback_serves_profile_path(): void
    {
        $this->get('/user/public-user-id')
            ->assertOk()
            ->assertViewIs('welcome');
    }

    public function test_guest_can_get_public_profile_without_linked_accounts(): void
    {
        $user = User::factory()->x('private-provider-id')->discord('private-discord-id')->create([
            'user_id' => 'public-user-id',
            'display_name' => 'Public User',
            'avatar_url' => null,
            'bio' => '公開プロフィールです。',
        ]);

        $this->getJson(route('api.users.show', ['userId' => $user->user_id]))
            ->assertOk()
            ->assertExactJson([
                'user_id' => 'public-user-id',
                'display_name' => 'Public User',
                'avatar_url' => null,
                'bio' => '公開プロフィールです。',
                'status' => 'active',
                'is_current_user' => false,
                'oauth_accounts' => [],
            ]);
    }

    public function test_current_user_profile_includes_account_details_for_management(): void
    {
        $user = User::factory()->x('owner-provider-id')->create([
            'user_id' => 'owner-user-id',
        ]);

        $this->actingAs($user)
            ->getJson(route('api.users.show', ['userId' => $user->user_id]))
            ->assertOk()
            ->assertJsonPath('is_current_user', true)
            ->assertJsonPath('oauth_accounts.0.provider_user_id', 'owner-provider-id');
    }

    public function test_other_authenticated_user_does_not_receive_account_details(): void
    {
        $profileUser = User::factory()->x('private-provider-id')->create([
            'user_id' => 'profile-user-id',
        ]);
        $viewer = User::factory()->create();

        $this->actingAs($viewer)
            ->getJson(route('api.users.show', ['userId' => $profileUser->user_id]))
            ->assertOk()
            ->assertJsonPath('is_current_user', false)
            ->assertJsonPath('oauth_accounts', []);
    }

    public function test_moderator_can_view_linked_accounts_without_provider_user_ids(): void
    {
        $profileUser = User::factory()->x('private-provider-id')->discord('private-discord-id')->create([
            'user_id' => 'profile-user-id',
        ]);
        $moderator = User::factory()->create();
        $moderator->moderatorMembership()->create();

        $this->actingAs($moderator)
            ->getJson(route('api.users.show', ['userId' => $profileUser->user_id]))
            ->assertOk()
            ->assertJsonPath('is_current_user', false)
            ->assertJsonPath('oauth_accounts', [
                ['provider' => 'discord'],
                ['provider' => 'x'],
            ])
            ->assertJsonMissingPath('oauth_accounts.0.provider_user_id');

        $moderator->update(['status' => UserStatus::Suspended]);

        $this->actingAs($moderator)
            ->getJson(route('api.users.show', ['userId' => $profileUser->user_id]))
            ->assertOk()
            ->assertJsonPath('oauth_accounts', []);
    }

    public function test_missing_or_deleted_profile_returns_not_found(): void
    {
        $deletedUser = User::factory()->create([
            'user_id' => 'deleted-user-id',
            'status' => UserStatus::Deleted,
        ]);

        $this->getJson(route('api.users.show', ['userId' => 'missing-user-id']))
            ->assertNotFound();
        $this->getJson(route('api.users.show', ['userId' => $deletedUser->user_id]))
            ->assertNotFound();
    }

    public function test_suspended_profile_reports_its_status(): void
    {
        $user = User::factory()->create([
            'status' => UserStatus::Suspended,
        ]);

        $this->getJson(route('api.users.show', ['userId' => $user->user_id]))
            ->assertOk()
            ->assertJsonPath('status', 'suspended');
    }

    public function test_moderator_can_suspend_and_reactivate_user(): void
    {
        $moderator = User::factory()->create();
        $moderator->moderatorMembership()->create();
        $user = User::factory()->create();

        $this->actingAs($moderator)
            ->patchJson(route('api.users.status.update', ['userId' => $user->user_id]), [
                'status' => 'suspended',
            ])
            ->assertOk()
            ->assertExactJson(['status' => 'suspended']);

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'status' => UserStatus::Suspended->value,
        ]);

        $this->actingAs($moderator)
            ->patchJson(route('api.users.status.update', ['userId' => $user->user_id]), [
                'status' => 'active',
            ])
            ->assertOk()
            ->assertExactJson(['status' => 'active']);
    }

    public function test_non_moderator_cannot_change_user_status(): void
    {
        $viewer = User::factory()->create();
        $user = User::factory()->create();

        $this->actingAs($viewer)
            ->patchJson(route('api.users.status.update', ['userId' => $user->user_id]), [
                'status' => 'suspended',
            ])
            ->assertForbidden();

        $this->assertSame(UserStatus::Active, $user->fresh()->status);
    }

    public function test_guest_cannot_change_user_status(): void
    {
        $user = User::factory()->create();

        $this->patchJson(route('api.users.status.update', ['userId' => $user->user_id]), [
            'status' => 'suspended',
        ])->assertUnauthorized();
    }

    public function test_user_status_update_rejects_invalid_status(): void
    {
        $moderator = User::factory()->create();
        $moderator->moderatorMembership()->create();
        $user = User::factory()->create();

        $this->actingAs($moderator)
            ->patchJson(route('api.users.status.update', ['userId' => $user->user_id]), [
                'status' => 'deleted',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');
    }
}
