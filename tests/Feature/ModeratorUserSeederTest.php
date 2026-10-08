<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class ModeratorUserSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_initial_moderator_is_seeded_and_authorized(): void
    {
        $this->seed();

        $moderator = User::findByUserId('01K5H7EFGH7ST9VWXYZabc');

        $this->assertNotNull($moderator);
        $this->assertDatabaseHas('moderator_users', [
            'user_id' => $moderator->getKey(),
        ]);
        $this->assertTrue(Gate::forUser($moderator)->allows('moderate'));
    }

    public function test_user_without_membership_is_not_authorized(): void
    {
        $user = User::factory()->create();

        $this->assertFalse(Gate::forUser($user)->allows('moderate'));
    }
}
