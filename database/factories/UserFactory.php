<?php

namespace Database\Factories;

use App\Enums\OAuthProvider;
use App\Models\User;
use App\Support\IdGenerator;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => IdGenerator::generate(),
            'display_name' => fake()->name(),
            'avatar_url' => fake()->optional()->imageUrl(256, 256),
        ];
    }

    public function x(?string $providerUserId = null): static
    {
        return $this->withOAuthAccount(OAuthProvider::X, $providerUserId);
    }

    public function discord(?string $providerUserId = null): static
    {
        return $this->withOAuthAccount(OAuthProvider::Discord, $providerUserId);
    }

    public function google(?string $providerUserId = null): static
    {
        return $this->withOAuthAccount(OAuthProvider::Google, $providerUserId);
    }

    private function withOAuthAccount(OAuthProvider $provider, ?string $providerUserId): static
    {
        return $this->afterCreating(function (User $user) use ($provider, $providerUserId): void {
            $user->oauthAccounts()->create([
                'provider' => $provider,
                'provider_user_id' => $providerUserId ?? fake()->unique()->numerify('##################'),
            ]);
        });
    }
}
