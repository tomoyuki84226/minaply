<?php

namespace Tests\Feature;

use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CurrentUserApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withHeader('Origin', 'http://minaply.local');
    }

    public function test_authenticated_user_can_get_only_current_user_fields(): void
    {
        $user = User::factory()->x('x-account')->discord('discord-account')->create([
            'user_id' => 'test-user-id',
            'display_name' => 'Test User',
            'avatar_url' => 'https://example.com/avatar.png',
            'bio' => 'テストユーザーの自己紹介です。',
        ]);

        $this->actingAs($user)
            ->getJson(route('api.me.show'))
            ->assertOk()
            ->assertExactJson([
                'user_id' => 'test-user-id',
                'display_name' => 'Test User',
                'avatar_url' => 'https://example.com/avatar.png',
                'bio' => 'テストユーザーの自己紹介です。',
                'status' => 'active',
                'is_moderator' => false,
                'oauth_accounts' => [
                    [
                        'provider' => 'discord',
                        'provider_user_id' => 'discord-account',
                    ],
                    [
                        'provider' => 'x',
                        'provider_user_id' => 'x-account',
                    ],
                ],
            ]);
    }

    public function test_current_user_response_reports_effective_moderator_permission(): void
    {
        $moderator = User::factory()->create();
        $moderator->moderatorMembership()->create();

        $this->actingAs($moderator)
            ->getJson(route('api.me.show'))
            ->assertOk()
            ->assertJsonPath('is_moderator', true);

        $moderator->update(['status' => UserStatus::Suspended]);

        $this->actingAs($moderator)
            ->getJson(route('api.me.show'))
            ->assertOk()
            ->assertJsonPath('is_moderator', false);
    }

    public function test_authenticated_user_can_update_profile(): void
    {
        $user = User::factory()->create([
            'display_name' => '変更前',
            'bio' => null,
        ]);

        $this->actingAs($user)
            ->postJson(route('api.me.update'), [
                'display_name' => '変更後の名前',
                'bio' => '新しい自己紹介',
            ])
            ->assertOk()
            ->assertJsonPath('display_name', '変更後の名前')
            ->assertJsonPath('bio', '新しい自己紹介');

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'display_name' => '変更後の名前',
            'bio' => '新しい自己紹介',
        ]);
    }

    public function test_authenticated_user_can_update_avatar(): void
    {
        Storage::fake('public');
        $user = User::factory()->create(['avatar_url' => null]);

        $response = $this->actingAs($user)
            ->post(route('api.me.update'), [
                'display_name' => 'Test User',
                'bio' => '',
                'avatar' => UploadedFile::fake()->image('avatar.png', 256, 256),
            ], ['Accept' => 'application/json']);

        $response->assertOk();
        $path = str($response->json('avatar_url'))->afterLast('/storage/')->toString();
        Storage::disk('public')->assertExists($path);
        $this->assertStringEndsWith('.png', $path);
        $this->assertSame('image/png', Storage::disk('public')->mimeType($path));
    }

    public function test_avatar_of_at_least_200_kilobytes_is_resized_and_stored_as_lossy_webp_with_transparency(): void
    {
        Storage::fake('public');
        $user = User::factory()->create(['avatar_url' => null]);
        $avatar = $this->createLargeTransparentPng();

        $response = $this->actingAs($user)
            ->post(route('api.me.update'), [
                'display_name' => 'Test User',
                'bio' => '',
                'avatar' => $avatar,
            ], ['Accept' => 'application/json']);

        $response->assertOk();
        $path = str($response->json('avatar_url'))->afterLast('/storage/')->toString();
        $storedPath = Storage::disk('public')->path($path);
        $storedImage = imagecreatefromwebp($storedPath);

        $this->assertStringEndsWith('.webp', $path);
        $this->assertLessThanOrEqual(200 * 1024, filesize($storedPath));
        $this->assertLessThan(600, imagesx($storedImage));
        $this->assertSame(127, imagecolorat($storedImage, 0, 0) >> 24 & 0x7F);

        imagedestroy($storedImage);
    }

    public function test_profile_update_validates_display_name_bio_and_avatar(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson(route('api.me.update'), [
                'display_name' => '',
                'bio' => str_repeat('あ', 501),
                'avatar' => UploadedFile::fake()->create('avatar.txt', 10, 'text/plain'),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['display_name', 'bio', 'avatar']);
    }

    public function test_profile_update_rejects_avatar_larger_than_two_megabytes(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('api.me.update'), [
                'display_name' => 'Test User',
                'bio' => '',
                'avatar' => UploadedFile::fake()->image('avatar.png')->size(2049),
            ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['avatar'])
            ->assertJsonPath('errors.avatar.0', 'アバター画像は2MB以内にしてください。');
    }

    public function test_guest_cannot_update_profile(): void
    {
        $this->postJson(route('api.me.update'), [
            'display_name' => 'Guest',
        ])->assertUnauthorized();
    }

    public function test_unauthenticated_request_returns_unauthorized(): void
    {
        $this->getJson(route('api.me.show'))
            ->assertUnauthorized()
            ->assertExactJson([
                'message' => 'Unauthenticated.',
            ]);
    }

    public function test_suspended_user_information_is_returned_for_suspended_mode(): void
    {
        $user = User::factory()->create([
            'status' => UserStatus::Suspended,
        ]);

        $this->actingAs($user)
            ->getJson(route('api.me.show'))
            ->assertOk()
            ->assertJsonPath('status', 'suspended');

        $this->assertAuthenticatedAs($user);
    }

    public function test_missing_user_returns_unauthorized(): void
    {
        $user = User::factory()->create();

        $this->withSession([
            Auth::guard()->getName() => $user->getAuthIdentifier(),
        ]);
        $user->delete();

        $this->getJson(route('api.me.show'))
            ->assertUnauthorized()
            ->assertExactJson([
                'message' => 'Unauthenticated.',
            ]);
    }

    public function test_deleted_user_returns_unauthorized_and_is_logged_out(): void
    {
        $user = User::factory()->create([
            'status' => UserStatus::Deleted,
        ]);

        $this->actingAs($user)
            ->getJson(route('api.me.show'))
            ->assertUnauthorized()
            ->assertExactJson([
                'message' => 'Unauthenticated.',
            ]);

        $this->assertGuest('web');
    }

    private function createLargeTransparentPng(): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'avatar-');
        $image = imagecreatetruecolor(600, 600);
        $random = 1;

        imagealphablending($image, false);
        imagesavealpha($image, true);

        for ($y = 0; $y < 600; $y++) {
            for ($x = 0; $x < 600; $x++) {
                $alpha = $x < 20 && $y < 20 ? 127 : 0;
                $random = (1664525 * $random + 1013904223) & 0xFFFFFFFF;
                $color = ($alpha << 24) | ($random & 0xFFFFFF);
                imagesetpixel($image, $x, $y, $color);
            }
        }

        imagepng($image, $path);
        imagedestroy($image);

        return new UploadedFile($path, 'avatar.png', 'image/png', null, true);
    }
}
