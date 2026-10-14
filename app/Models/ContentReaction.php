<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContentReaction extends Model
{
    protected $fillable = ['user_id', 'ply_id', 'ply_comment_id', 'reaction'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Ply, $this> */
    public function ply(): BelongsTo
    {
        return $this->belongsTo(Ply::class);
    }

    /** @return BelongsTo<PlyComment, $this> */
    public function plyComment(): BelongsTo
    {
        return $this->belongsTo(PlyComment::class);
    }
}
