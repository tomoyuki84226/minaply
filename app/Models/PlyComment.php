<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class PlyComment extends Model
{
    use SoftDeletes;

    public const UPDATED_AT = null;

    protected $fillable = ['comment_id', 'ply_id', 'user_id', 'post_request_context_id', 'body'];

    protected $casts = ['deleted_at' => 'immutable_datetime'];

    public function getRouteKeyName(): string
    {
        return 'comment_id';
    }

    /** @return BelongsTo<Ply, $this> */
    public function ply(): BelongsTo
    {
        return $this->belongsTo(Ply::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<PostRequestContext, $this> */
    public function postRequestContext(): BelongsTo
    {
        return $this->belongsTo(PostRequestContext::class);
    }

    /** @return HasMany<PlyCommentAttachment, $this> */
    public function attachments(): HasMany
    {
        return $this->hasMany(PlyCommentAttachment::class);
    }

    /** @return HasMany<ContentReaction, $this> */
    public function reactions(): HasMany
    {
        return $this->hasMany(ContentReaction::class);
    }
}
