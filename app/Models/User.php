<?php

namespace App\Models;

use App\Enums\UserStatus;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $attributes = [
        'status' => 'active',
    ];

    protected $fillable = [
        'user_id',
        'display_name',
        'avatar_url',
        'bio',
        'status',
    ];

    protected $casts = [
        'status' => UserStatus::class,
    ];

    /** @return HasMany<AuthenticationEvent, $this> */
    public function authenticationEvents(): HasMany
    {
        return $this->hasMany(AuthenticationEvent::class);
    }

    /** @return HasMany<OAuthAccount, $this> */
    public function oauthAccounts(): HasMany
    {
        return $this->hasMany(OAuthAccount::class);
    }

    /** @return HasOne<ModeratorUser, $this> */
    public function moderatorMembership(): HasOne
    {
        return $this->hasOne(ModeratorUser::class);
    }

    public function isModerator(): bool
    {
        return $this->status === UserStatus::Active
            && $this->moderatorMembership()->exists();
    }

    public static function findByUserId(string $userId): ?self
    {
        return self::query()
            ->select(['id', 'user_id', 'display_name', 'avatar_url', 'bio', 'status', 'created_at', 'updated_at'])
            ->where('user_id', $userId)
            ->first();
    }
}
