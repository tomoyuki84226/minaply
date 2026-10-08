<?php

namespace App\Models;

use App\Enums\AuthenticationEventType;
use App\Enums\OAuthProvider;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuthenticationEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'user_id',
        'event_type',
        'login_method',
        'provider_user_id',
        'request_id',
        'session_id_hash',
        'browser_id_hash',
        'ip_address',
        'user_agent',
        'failure_reason',
    ];

    protected $casts = [
        'event_type' => AuthenticationEventType::class,
        'login_method' => OAuthProvider::class,
    ];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
