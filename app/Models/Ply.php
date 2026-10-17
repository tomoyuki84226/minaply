<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Ply extends Model
{
    use SoftDeletes;

    public const UPDATED_AT = null;

    protected $table = 'plys';

    protected $fillable = ['ply_id', 'link_card_id', 'user_id', 'post_request_context_id', 'body'];

    protected $casts = ['deleted_at' => 'immutable_datetime'];

    public function getRouteKeyName(): string
    {
        return 'ply_id';
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<LinkCard, $this> */
    public function card(): BelongsTo
    {
        return $this->belongsTo(LinkCard::class, 'link_card_id');
    }

    /** @return BelongsTo<PostRequestContext, $this> */
    public function postRequestContext(): BelongsTo
    {
        return $this->belongsTo(PostRequestContext::class);
    }

    /** @return HasMany<PlyAttachment, $this> */
    public function attachments(): HasMany
    {
        return $this->hasMany(PlyAttachment::class);
    }

    /** @return HasMany<PlyComment, $this> */
    public function comments(): HasMany
    {
        return $this->hasMany(PlyComment::class);
    }

    /** @return HasMany<ContentReaction, $this> */
    public function reactions(): HasMany
    {
        return $this->hasMany(ContentReaction::class);
    }
}
